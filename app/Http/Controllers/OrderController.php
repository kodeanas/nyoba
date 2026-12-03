<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Server;
use App\Services\MinecraftPlayerDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pembelian (potong Coin → pesanan) dan halaman "Pesanan Saya" untuk pemain store.
 */
class OrderController extends Controller
{
    /**
     * Beli produk dari halaman detail. Produk custom wajib mengisi form-nya dulu.
     */
    public function store(Request $request, MinecraftPlayerDirectory $directory, string $categorySlug, string $productSlug): RedirectResponse
    {
        $server = Server::query()->where('slug', StoreController::SERVER_SLUG)->firstOrFail();
        $product = $server->findActiveProduct($categorySlug, $productSlug);
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        if (! StoreAccessController::canPurchase($player, $directory)) {
            $request->session()->forget(StoreAccessController::SESSION_KEY);

            return redirect()->guest(route('evertalemc.store'))
                ->withErrors(['nickname' => 'Masukkan nickname-mu lagi supaya kami bisa memastikan akunnya ada di server.']);
        }

        $validated = $request->validate($product->customFieldRules(), [], $product->customFieldAttributeNames());

        $order = Order::place($player, $product, $product->customInputsFrom($validated['custom'] ?? []));

        return redirect()->route('evertalemc.orders.show', $order)
            ->with('status', $product->isCustom()
                ? 'Pembayaran berhasil! Kirim kode pesanan ke WhatsApp admin supaya segera diproses.'
                : 'Pembayaran berhasil! Pesananmu sedang dikirim ke akun Minecraft-mu.');
    }

    public function index(Request $request): View|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        return view('orders.index', [
            'player' => $player,
            'orders' => $player->orders()->latestFirst()->paginate(10),
        ]);
    }

    /**
     * Detail pesanan + kode & tombol WhatsApp. Hanya pemilik pesanan yang bisa membuka.
     */
    public function show(Request $request, Order $order): View|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        abort_unless($order->player_id === $player->id, 404);

        return view('orders.show', [
            'player' => $player,
            'order' => $order->setRelation('player', $player),
        ]);
    }
}
