<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\OrderStatus;
use App\PaymentGateway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pembeli store untuk kotak Top Customer & Pembelian Terbaru. Hanya pesanan yang sudah dibayar dan tidak ditolak/di-refund,
 * dari mode pembayaran yang sedang dipakai: transaksi uji Sandbox otomatis hilang setelah pindah ke Production.
 */
class StoreBuyers
{
    /** Jumlah avatar di Pembelian Terbaru. */
    public const LATEST_LIMIT = 10;

    /**
     * Pemain dengan total belanja terbesar bulan ini. Total sama = yang lebih dulu mencapainya.
     */
    public function topCustomer(Server $server): ?Player
    {
        return $this->playersOf(
            $this->paidOrders($server)
                ->where('paid_at', '>=', now()->startOfMonth())
                ->orderByRaw('SUM(price) DESC')
                ->orderByRaw('MAX(paid_at) ASC')
                ->limit(1)
        )->first();
    }

    /**
     * Pembeli terbaru, satu pemain tampil sekali (urut pembelian terakhirnya).
     *
     * @return Collection<int, Player>
     */
    public function latest(Server $server): Collection
    {
        return $this->playersOf(
            $this->paidOrders($server)
                ->orderByRaw('MAX(paid_at) DESC')
                ->orderByRaw('MAX(id) DESC')
                ->limit(self::LATEST_LIMIT)
        );
    }

    /**
     * @return Builder<Order>
     */
    private function paidOrders(Server $server): Builder
    {
        return Order::query()
            ->where('server_id', $server->id)
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::Completed])
            ->whereNotNull('paid_at')
            ->where('price', '>', 0)
            ->where('gateway_mode', PaymentGateway::active()->mode())
            ->groupBy('player_id');
    }

    /**
     * @param  Builder<Order>  $orders
     * @return Collection<int, Player>
     */
    private function playersOf(Builder $orders): Collection
    {
        $playerIds = $orders->pluck('player_id');

        return Player::query()->findMany($playerIds)
            ->sortBy(fn (Player $player): int|false => $playerIds->search($player->id))
            ->values();
    }
}
