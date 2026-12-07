<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Server;
use App\ProductOption;
use App\Services\MinecraftPlayerDirectory;
use App\Services\RankUpgrade;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pembelian (potong Coin → pesanan) dan halaman "Pesanan Saya" untuk pemain store.
 */
class OrderController extends Controller
{
    /**
     * Beli produk dari halaman detail. Produk custom wajib mengisi form-nya dulu.
     */
    public function store(Request $request, MinecraftPlayerDirectory $directory, RankUpgrade $rankUpgrade, string $categorySlug, string $productSlug): RedirectResponse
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

        $optionKeys = array_map(fn (ProductOption $option): string => $option->key, $product->purchaseOptions());

        $validated = $request->validate([
            'option' => $product->hasDurationOptions() ? ['required', 'string', Rule::in($optionKeys)] : ['nullable'],
            'expected_price' => ['nullable', 'integer'],
            ...$product->customFieldRules(),
        ], [
            'option.required' => 'Pilih durasi dulu.',
            'option.in' => 'Pilihan durasi ini sudah tidak tersedia. Pilih lagi.',
        ], $product->customFieldAttributeNames());

        $option = $product->findPurchaseOption($validated['option'] ?? null) ?? $product->purchaseOptions()[0];
        $quote = $rankUpgrade->quoteFor($product, $option, $player);

        if ($quote->isOwned) {
            throw ValidationException::withMessages(['option' => $product->isBundle()
                ? 'Kamu sudah punya rank di paket ini atau yang lebih tinggi.'
                : 'Kamu sudah punya rank ini atau yang lebih tinggi.']);
        }

        if (isset($validated['expected_price']) && (int) $validated['expected_price'] !== $quote->priceCoins) {
            throw ValidationException::withMessages(['price' => 'Harga berubah karena rank-mu baru diperbarui. Cek lagi sebelum membayar.']);
        }

        $order = Order::place($player, $product, $product->customInputsFrom($validated['custom'] ?? []), $quote);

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
