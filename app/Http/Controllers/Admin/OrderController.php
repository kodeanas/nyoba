<?php

namespace App\Http\Controllers\Admin;

use App\DeliveryStatus;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\RejectOrderRequest;
use App\Models\Order;
use App\Models\Server;
use App\OrderStatus;
use App\PaymentGateway;
use App\Rupiah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pesanan server yang sedang dikelola, plus status pembayaran QRIS-nya. Produk custom diproses di sini setelah pemain
 * mengirim kode lewat WhatsApp. Admin bisa memaksa cek ulang pembayaran bila notifikasi penyedia telat.
 */
class OrderController extends Controller
{
    private const IN_FLIGHT_MESSAGE = 'Pesanan ini sedang dikirim otomatis oleh server. Tunggu sekitar 2 menit, lalu cek lagi statusnya.';

    public function index(Request $request): View
    {
        $server = $this->currentServer($request);
        $status = OrderStatus::tryFrom((string) $request->query('status')) ?? OrderStatus::Pending;
        $search = trim((string) $request->query('cari'));

        $orders = $server->orders()
            ->with(['player', 'delivery'])
            ->where('status', $status)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('code', '%'.strtoupper($search).'%')
                ->orWhereHas('player', fn ($query) => $query->whereLike('name', "%{$search}%"))))
            ->latestFirst()
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'selectedStatus' => $status,
            'statusCounts' => $server->orders()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'search' => $search,
            'revenueToday' => (int) $server->orders()->paid()->where('paid_at', '>=', today())->sum('price'),
            'revenueThisMonth' => (int) $server->orders()->paid()->where('paid_at', '>=', today()->startOfMonth())->sum('price'),
            'activeGateway' => PaymentGateway::active(),
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        $this->ensureBelongsToCurrentServer($request, $order);

        return view('admin.orders.show', [
            'order' => $order->load(['player', 'product.category', 'delivery']),
        ]);
    }

    /**
     * Tandai selesai — kode pesanan terpakai.
     */
    public function complete(Request $request, Order $order): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $order);

        if (! $order->isPending()) {
            return back()->with('error', "Pesanan {$order->code} sudah diproses sebelumnya.");
        }

        if ($order->delivery?->isInFlight()) {
            return back()->with('error', self::IN_FLIGHT_MESSAGE);
        }

        $order->complete();

        return redirect()->route('admin.orders.show', $order)->with('status', "Pesanan {$order->code} ditandai selesai.");
    }

    /**
     * Tolak pesanan yang sudah dibayar — uangnya dikembalikan admin secara manual (transfer di luar sistem).
     */
    public function reject(RejectOrderRequest $request, Order $order): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $order);

        if (! $order->isPending()) {
            return back()->with('error', "Pesanan {$order->code} sudah diproses sebelumnya.");
        }

        if ($order->delivery?->isInFlight()) {
            return back()->with('error', self::IN_FLIGHT_MESSAGE);
        }

        $order->reject($request->validated('reason'));

        return redirect()->route('admin.orders.show', $order)
            ->with('status', "Pesanan {$order->code} ditolak. Kembalikan ".Rupiah::format($order->price)." ke {$order->player->name} secara manual.");
    }

    /**
     * Kirim ulang pengiriman otomatis yang gagal (mis. setelah command produk diperbaiki atau plugin dibenahi).
     */
    public function resendDelivery(Request $request, Order $order): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $order);

        $delivery = $order->delivery;

        if (! $order->isPending() || $delivery?->status !== DeliveryStatus::Failed) {
            return back()->with('error', "Pengiriman pesanan {$order->code} tidak bisa dikirim ulang.");
        }

        $delivery->retry();

        return redirect()->route('admin.orders.show', $order)
            ->with('status', "Pesanan {$order->code} masuk antrean lagi dan akan dikirim saat server menarik antrean berikutnya.");
    }

    /**
     * Cek ulang status pembayaran ke penyedia — untuk pemain yang sudah bayar tapi pesanannya belum diproses.
     */
    public function sync(Request $request, Order $order): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $order);

        if ($order->gateway === null) {
            return back()->with('error', "Pesanan {$order->code} tidak dibayar lewat penyedia pembayaran.");
        }

        $previousStatus = $order->status;

        try {
            $order->syncWithGateway();
        } catch (PaymentGatewayException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = $order->status === $previousStatus
            ? "Status {$order->code} di {$order->gateway->label()}: ".($order->gateway_status ?? 'belum ada transaksi').'. Tidak ada perubahan.'
            : "Status {$order->code} diperbarui: {$order->status->label()}.";

        return redirect()->route('admin.orders.show', $order)->with('status', $message);
    }

    private function currentServer(Request $request): Server
    {
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        abort_unless($server instanceof Server, 404, 'Belum ada server. Jalankan seeder server terlebih dahulu.');

        return $server;
    }

    private function ensureBelongsToCurrentServer(Request $request, Order $order): void
    {
        abort_unless($order->server_id === $this->currentServer($request)->id, 404);
    }
}
