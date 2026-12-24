<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentGatewayException;
use App\Models\Order;
use App\Models\Server;
use App\OrderStatus;
use App\PaymentGateway;
use App\ProductOption;
use App\PurchaseQuote;
use App\Rupiah;
use App\Services\MidtransSnap;
use App\Services\MinecraftPlayerDirectory;
use App\Services\RankUpgrade;
use App\Services\Tripay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pembelian (pesanan → bayar QRIS Midtrans/Tripay → dikirim setelah lunas) dan halaman "Pesanan Saya" untuk pemain store.
 */
class OrderController extends Controller
{
    /** Maksimal checkout baru per pemain per jam (mencegah spam transaksi di penyedia pembayaran). */
    private const CHECKOUTS_PER_HOUR = 10;

    /** Jeda minimal cek status ke penyedia saat pemain membuka/refresh halaman pesanan. */
    private const STATUS_CHECK_COOLDOWN_SECONDS = 5;

    /**
     * Beli produk dari halaman detail. Produk custom wajib mengisi form-nya dulu.
     */
    public function store(Request $request, MinecraftPlayerDirectory $directory, RankUpgrade $rankUpgrade, MidtransSnap $midtrans, Tripay $tripay, string $categorySlug, string $productSlug): RedirectResponse
    {
        $server = Server::currentOrFail();
        $product = $server->findActiveProduct($categorySlug, $productSlug);
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('server.store'));
        }

        if (! StoreAccessController::canPurchase($server, $player, $directory)) {
            $request->session()->forget(StoreAccessController::SESSION_KEY);

            return redirect()->guest(route('server.store'))
                ->withErrors(['nickname' => "Masukkan nickname-mu lagi supaya kami bisa memastikan akunnya ada di {$server->name}."]);
        }

        $optionKeys = array_map(fn (ProductOption $option): string => $option->key, $product->purchaseOptions());

        $validated = $request->validate([
            'option' => $product->hasDurationOptions() ? ['required', 'string', Rule::in($optionKeys)] : ['nullable'],
            'expected_price' => ['nullable', 'integer'],
            'custom_price' => $product->isCustomBalance()
                ? ['required', 'integer', 'min:'.$product->customBalanceMinPrice(), 'max:'.$product->customBalanceMaxPrice()]
                : ['nullable'],
            ...$product->customFieldRules(),
        ], [
            'custom_price.required' => 'Isi nominal pembelian dulu.',
            'custom_price.integer' => 'Nominal harus angka bulat.',
            'custom_price.min' => 'Nominal minimal '.Rupiah::format($product->customBalanceMinPrice()).'.',
            'custom_price.max' => 'Nominal maksimal '.Rupiah::format($product->customBalanceMaxPrice()).'.',
            'option.required' => 'Pilih durasi dulu.',
            'option.in' => 'Pilihan durasi ini sudah tidak tersedia. Pilih lagi.',
        ], $product->customFieldAttributeNames());

        if ($product->isCustomBalance()) {
            $option = $product->customBalanceOption((int) $validated['custom_price']);
            $quote = PurchaseQuote::fullPrice($option);
        } else {
            $option = $product->findPurchaseOption($validated['option'] ?? null) ?? $product->purchaseOptions()[0];
            $quote = $rankUpgrade->quoteFor($product, $option, $player);
        }

        if ($quote->isOwned) {
            throw ValidationException::withMessages(['option' => $product->isBundle()
                ? 'Kamu sudah punya rank di paket ini atau yang lebih tinggi.'
                : 'Kamu sudah punya rank ini atau yang lebih tinggi.']);
        }

        if (isset($validated['expected_price']) && (int) $validated['expected_price'] !== $quote->price) {
            throw ValidationException::withMessages(['price' => 'Harga berubah karena rank-mu baru diperbarui. Cek lagi sebelum membayar.']);
        }

        $gateway = PaymentGateway::active();

        $unfinished = $product->isCustom() ? null : $player->orders()
            ->where('product_id', $product->id)
            ->where('option_label', $option->orderLabel())
            ->where('price', Order::payableAmount($quote->price))
            ->where('gateway', $gateway)
            ->where('status', OrderStatus::AwaitingPayment)
            ->where('expires_at', '>', now()->addMinutes(5))
            ->latestFirst()
            ->first();

        if ($unfinished?->canBePaid()) {
            return redirect()->route('server.orders.show', ['server' => $unfinished->server, 'order' => $unfinished])
                ->with('status', 'Kamu masih punya pembayaran untuk produk ini yang belum selesai. Lanjutkan di sini.');
        }

        if (Order::payableAmount($quote->price) > 0 && ! $gateway->isConfigured()) {
            return back()->with('error', 'Pembayaran sedang tidak tersedia. Coba lagi nanti atau hubungi admin.');
        }

        $rateKey = 'store-checkout:'.$player->id;

        if (RateLimiter::tooManyAttempts($rateKey, self::CHECKOUTS_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($rateKey) / 60);

            return back()->with('error', "Terlalu banyak percobaan pembelian. Coba lagi dalam {$minutes} menit.");
        }

        RateLimiter::hit($rateKey, 3600);

        $order = Order::place($player, $product, $product->customInputsFrom($validated['custom'] ?? []), $quote, $gateway);

        if (! $order->isAwaitingPayment()) {
            return redirect()->route('server.orders.show', $order)->with('status', $this->paidMessage($order));
        }

        $returnUrl = route('server.orders.show', $order);

        try {
            if ($gateway === PaymentGateway::Tripay) {
                $transaction = $tripay->createTransaction($order, $returnUrl, $gateway->callbackUrl());

                $order->update([
                    'gateway_transaction_id' => $transaction['reference'],
                    'gateway_status' => strtolower($transaction['status']),
                    'checkout_url' => $transaction['checkout_url'],
                    'qr_url' => $transaction['qr_url'],
                    'qr_string' => $transaction['qr_string'],
                    'gateway_fee' => $transaction['fee_merchant'],
                ]);
            } else {
                $snap = $midtrans->createTransaction($order, $returnUrl);

                $order->update(['snap_token' => $snap['token'], 'snap_redirect_url' => $snap['redirect_url']]);
            }
        } catch (PaymentGatewayException $exception) {
            Log::error($exception->getMessage(), ['order' => $order->code]);
            $order->update(['status' => OrderStatus::Cancelled, 'admin_note' => "Gagal membuat transaksi {$gateway->label()}."]);

            return back()->with('error', 'Pembayaran gagal dibuat. Coba beberapa saat lagi.');
        }

        return redirect()->route('server.orders.show', $order)->with('open_payment', true);
    }

    public function index(Request $request): View|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('server.store'));
        }

        return view('orders.index', [
            'player' => $player,
            'orders' => $player->orders()->latestFirst()->paginate(10),
        ]);
    }

    /**
     * Detail pesanan: QR pembayaran selama belum dibayar (status dicek ke penyedia, dibatasi jedanya), lalu kode &
     * tombol WhatsApp untuk produk custom. Hanya pemilik pesanan yang bisa membuka. Akun pemain berlaku di semua server, jadi
     * "Pesanan Saya" memuat pesanan semua server; pesanan server lain dibuka di halaman server-nya sendiri.
     */
    public function show(Request $request, Order $order, MidtransSnap $midtrans): View|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('server.store'));
        }

        abort_unless($order->player_id === $player->id, 404);

        if ($order->server_id !== Server::currentOrFail()->id && $order->server !== null) {
            return redirect()->route('server.orders.show', ['server' => $order->server, 'order' => $order]);
        }

        $order->setRelation('player', $player);
        $this->refreshPaymentStatus($order);

        return view('orders.show', [
            'player' => $player,
            'order' => $order,
            'canBePaid' => $order->canBePaid(),
            'snapJsUrl' => $midtrans->snapJsUrl(),
            'clientKey' => $midtrans->clientKey(),
        ]);
    }

    /**
     * Status pesanan untuk halaman QR yang sedang terbuka (dicek berkala oleh JS); halaman di-reload saat berubah.
     */
    public function status(Request $request, Order $order): JsonResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        abort_unless($player !== null && $order->player_id === $player->id, 404);

        $this->refreshPaymentStatus($order);

        return response()->json(['status' => $order->status->value]);
    }

    /**
     * Cek status ke penyedia selama pesanan belum dibayar, paling sering sekali per jeda cooldown.
     */
    private function refreshPaymentStatus(Order $order): void
    {
        if (! $order->isAwaitingPayment() || $order->gateway === null || ! $order->gateway->isConfigured()
            || ! Cache::add('order-payment-check:'.$order->id, true, self::STATUS_CHECK_COOLDOWN_SECONDS)) {
            return;
        }

        try {
            $order->syncWithGateway();
        } catch (PaymentGatewayException $exception) {
            Log::warning($exception->getMessage(), ['order' => $order->code]);
        }
    }

    private function paidMessage(Order $order): string
    {
        return $order->delivery_commands === null
            ? 'Kirim kode pesanan ke WhatsApp admin supaya segera diproses.'
            : 'Pesananmu sedang dikirim ke akun Minecraft-mu.';
    }
}
