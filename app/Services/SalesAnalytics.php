<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\Models\Setting;
use App\OrderStatus;
use App\PaymentGateway;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Analitik penjualan dashboard admin. Hanya pesanan dari mode pembayaran yang sedang dipakai (Sandbox/Production),
 * jadi transaksi uji coba tidak tercampur setelah pindah ke Production.
 *
 * Omzet = pesanan lunas yang tidak ditolak (berdasarkan waktu bayar). Biaya = fee_merchant asli dari Tripay; bila tidak
 * tercatat (pesanan lama / Midtrans) memakai estimasi tarif dari Global Setting. Pesanan yang ditolak & di-refund tidak
 * masuk omzet, tapi biaya transaksinya tetap terhitung karena sudah dipotong penyedia.
 */
class SalesAnalytics
{
    /** Rentang lebih panjang dari ini ditampilkan per bulan, bukan per hari. */
    public const MAX_DAILY_POINTS = 62;

    public const TOP_LIMIT = 10;

    /**
     * @return array{
     *     summary: array{gross: int, fees: int, estimated_fees: int, net: int, transactions: int, average: int, refunded_count: int, refunded_amount: int},
     *     previous: array{gross: int, net: int, transactions: int},
     *     series: array{granularity: string, points: list<array{label: string, gross: int, net: int, transactions: int}>},
     *     products: list<array{name: string, category: string, server: string, quantity: int, gross: int}>,
     *     categories: list<array{name: string, server: string, quantity: int, gross: int}>,
     *     buyers: list<array{name: string, edition: string, transactions: int, gross: int}>,
     *     servers: list<array{name: string, transactions: int, gross: int, net: int}>,
     *     conversion: array{created: int, paid: int, cancelled: int, awaiting: int, rate: float|null},
     * }
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to, ?Server $server): array
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();

        $orders = $this->paidOrders($from, $to, $server);
        $sales = $orders->reject(fn (Order $order): bool => $order->status === OrderStatus::Rejected);
        $refunds = $orders->filter(fn (Order $order): bool => $order->status === OrderStatus::Rejected);

        $days = (int) $from->diffInDays($to->startOfDay()) + 1;
        $previousOrders = $this->paidOrders($from->subDays($days), $from->subSecond(), $server);
        $serverNames = Server::query()->pluck('name', 'id');

        return [
            'summary' => [
                ...$this->totals($orders),
                'estimated_fees' => $orders->whereNull('gateway_fee')->sum(fn (Order $order): int => $this->feeOf($order)),
                'average' => $sales->isEmpty() ? 0 : intdiv((int) $sales->sum('price'), $sales->count()),
                'refunded_count' => $refunds->count(),
                'refunded_amount' => (int) $refunds->sum('price'),
            ],
            'previous' => $this->totals($previousOrders),
            'series' => $this->series($orders, $from, $to, $days),
            'products' => $this->topProducts($sales, $serverNames),
            'categories' => $this->topCategories($sales, $serverNames),
            'buyers' => $this->topBuyers($sales),
            'servers' => $server === null ? $this->perServer($orders, $serverNames) : [],
            'conversion' => $this->conversion($from, $to, $server),
        ];
    }

    /**
     * Biaya transaksi satu pesanan: angka asli dari penyedia, atau estimasi tarif bila tidak tercatat.
     */
    public function feeOf(Order $order): int
    {
        return $order->gateway_fee ?? self::estimatedFee($order->price);
    }

    /**
     * Estimasi biaya QRIS: flat + persen dari harga, dibulatkan ke atas. Pesanan gratis tidak berbiaya.
     */
    public static function estimatedFee(int $price): int
    {
        if ($price <= 0) {
            return 0;
        }

        $flat = (int) Setting::get(Setting::PAYMENT_FEE_FLAT);
        $percent = (float) Setting::get(Setting::PAYMENT_FEE_PERCENT);

        return $flat + (int) ceil($price * $percent / 100);
    }

    /**
     * Pesanan lunas (termasuk yang ditolak) dengan waktu bayar di rentang ini.
     *
     * @return Collection<int, Order>
     */
    private function paidOrders(CarbonImmutable $from, CarbonImmutable $to, ?Server $server): Collection
    {
        return $this->ordersOf($server)
            ->paid()
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::Completed, OrderStatus::Rejected])
            ->whereBetween('paid_at', [$from, $to])
            ->get(['id', 'server_id', 'player_id', 'product_id', 'product_name', 'category_name', 'price', 'gateway_fee', 'status', 'paid_at'])
            ->toBase();
    }

    /**
     * @return Builder<Order>
     */
    private function ordersOf(?Server $server): Builder
    {
        return Order::query()
            ->where('gateway_mode', PaymentGateway::active()->mode())
            ->when($server, fn (Builder $query, Server $server): Builder => $query->where('server_id', $server->id));
    }

    /**
     * @param  Collection<int, Order>  $orders  pesanan lunas termasuk yang ditolak
     * @return array{gross: int, fees: int, net: int, transactions: int}
     */
    private function totals(Collection $orders): array
    {
        $sales = $orders->reject(fn (Order $order): bool => $order->status === OrderStatus::Rejected);
        $gross = (int) $sales->sum('price');
        $fees = (int) $orders->sum(fn (Order $order): int => $this->feeOf($order));

        return ['gross' => $gross, 'fees' => $fees, 'net' => $gross - $fees, 'transactions' => $sales->count()];
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return array{granularity: string, points: list<array{label: string, gross: int, net: int, transactions: int}>}
     */
    private function series(Collection $orders, CarbonImmutable $from, CarbonImmutable $to, int $days): array
    {
        $isDaily = $days <= self::MAX_DAILY_POINTS;
        $bucketFormat = $isDaily ? 'Y-m-d' : 'Y-m';
        $grouped = $orders->groupBy(fn (Order $order): string => $order->paid_at->format($bucketFormat));
        $period = CarbonPeriod::create($isDaily ? $from : $from->startOfMonth(), $isDaily ? '1 day' : '1 month', $to);

        $points = [];

        foreach ($period as $date) {
            $totals = $this->totals($grouped->get($date->format($bucketFormat), collect()));

            $points[] = [
                'label' => $isDaily ? $date->translatedFormat('j M') : $date->translatedFormat('M Y'),
                'gross' => $totals['gross'],
                'net' => $totals['net'],
                'transactions' => $totals['transactions'],
            ];
        }

        return ['granularity' => $isDaily ? 'day' : 'month', 'points' => $points];
    }

    /**
     * @param  Collection<int, Order>  $sales
     * @param  Collection<int, string>  $serverNames
     * @return list<array{name: string, category: string, server: string, quantity: int, gross: int}>
     */
    private function topProducts(Collection $sales, Collection $serverNames): array
    {
        return $sales
            ->groupBy(fn (Order $order): string => $order->product_id !== null ? 'id:'.$order->product_id : $order->server_id.'|'.$order->product_name)
            ->map(fn (Collection $orders): array => [
                'name' => $orders->sortByDesc('paid_at')->first()->product_name,
                'category' => $orders->first()->category_name,
                'server' => (string) $serverNames->get($orders->first()->server_id),
                'quantity' => $orders->count(),
                'gross' => (int) $orders->sum('price'),
            ])
            ->sortByDesc('gross')->take(self::TOP_LIMIT)->values()->all();
    }

    /**
     * @param  Collection<int, Order>  $sales
     * @param  Collection<int, string>  $serverNames
     * @return list<array{name: string, server: string, quantity: int, gross: int}>
     */
    private function topCategories(Collection $sales, Collection $serverNames): array
    {
        return $sales
            ->groupBy(fn (Order $order): string => $order->server_id.'|'.$order->category_name)
            ->map(fn (Collection $orders): array => [
                'name' => $orders->first()->category_name,
                'server' => (string) $serverNames->get($orders->first()->server_id),
                'quantity' => $orders->count(),
                'gross' => (int) $orders->sum('price'),
            ])
            ->sortByDesc('gross')->take(self::TOP_LIMIT)->values()->all();
    }

    /**
     * @param  Collection<int, Order>  $sales
     * @return list<array{name: string, edition: string, transactions: int, gross: int}>
     */
    private function topBuyers(Collection $sales): array
    {
        $totals = $sales->groupBy('player_id')
            ->map(fn (Collection $orders): array => ['transactions' => $orders->count(), 'gross' => (int) $orders->sum('price')])
            ->sortByDesc('gross')->take(self::TOP_LIMIT);

        $players = Player::query()->findMany($totals->keys())->keyBy('id');

        return $totals->map(fn (array $total, int $playerId): array => [
            'name' => $players->get($playerId)?->name ?? '-',
            'edition' => $players->get($playerId)?->editionLabel() ?? '',
            ...$total,
        ])->values()->all();
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @param  Collection<int, string>  $serverNames
     * @return list<array{name: string, transactions: int, gross: int, net: int}>
     */
    private function perServer(Collection $orders, Collection $serverNames): array
    {
        return $orders->groupBy('server_id')
            ->map(fn (Collection $serverOrders, int $serverId): array => [
                'name' => (string) $serverNames->get($serverId),
                ...collect($this->totals($serverOrders))->only(['transactions', 'gross', 'net'])->all(),
            ])
            ->sortByDesc('gross')->values()->all();
    }

    /**
     * Pesanan yang dibuat di rentang ini: berapa yang akhirnya dibayar vs kedaluwarsa.
     *
     * @return array{created: int, paid: int, cancelled: int, awaiting: int, rate: float|null}
     */
    private function conversion(CarbonImmutable $from, CarbonImmutable $to, ?Server $server): array
    {
        $counts = $this->ordersOf($server)
            ->where('price', '>', 0)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn (mixed $total): int => (int) $total);

        $paid = collect(OrderStatus::cases())->filter(fn (OrderStatus $status): bool => $status->isPaid())
            ->sum(fn (OrderStatus $status): int => $counts->get($status->value, 0));
        $cancelled = $counts->get(OrderStatus::Cancelled->value, 0);
        $finished = $paid + $cancelled;

        return [
            'created' => (int) $counts->sum(),
            'paid' => $paid,
            'cancelled' => $cancelled,
            'awaiting' => $counts->get(OrderStatus::AwaitingPayment->value, 0),
            'rate' => $finished === 0 ? null : round($paid / $finished * 100, 1),
        ];
    }
}
