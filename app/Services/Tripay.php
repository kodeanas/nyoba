<?php

namespace App\Services;

use App\Exceptions\TripayException;
use App\Models\Order;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Klien Tripay (closed payment QRIS): membuat transaksi, cek detail, dan verifikasi signature callback.
 * Kunci diambil dari .env (TRIPAY_MERCHANT_CODE, TRIPAY_API_KEY, TRIPAY_PRIVATE_KEY, TRIPAY_IS_PRODUCTION).
 *
 * @see https://tripay.co.id/developer
 */
class Tripay
{
    /** Kode channel pembayaran yang dipakai. Hanya QRIS. */
    public const PAYMENT_METHOD = 'QRIS';

    /** Nilai header X-Callback-Event untuk perubahan status pembayaran. */
    public const CALLBACK_EVENT = 'payment_status';

    private const REQUEST_TIMEOUT_SECONDS = 15;

    public function __construct(
        #[Config('services.tripay.merchant_code')] private readonly ?string $merchantCode,
        #[Config('services.tripay.api_key')] private readonly ?string $apiKey,
        #[Config('services.tripay.private_key')] private readonly ?string $privateKey,
        #[Config('services.tripay.is_production')] private readonly bool $isProduction = false,
        #[Config('services.tripay.customer_email_domain')] private readonly ?string $customerEmailDomain = null,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->merchantCode) && filled($this->apiKey) && filled($this->privateKey);
    }

    public function isProduction(): bool
    {
        return $this->isProduction;
    }

    public function mode(): string
    {
        return $this->isProduction ? 'production' : 'sandbox';
    }

    /**
     * Buat transaksi QRIS untuk pesanan. Batas bayar = $order->expires_at. Pemain membayar persis harga pesanan
     * (biaya QRIS ditanggung merchant — atur di dashboard Tripay).
     *
     * @return array{reference: string, checkout_url: string|null, qr_url: string|null, qr_string: string|null, status: string, fee_merchant: int|null}
     *
     * @throws TripayException
     */
    public function createTransaction(Order $order, string $returnUrl, string $callbackUrl): array
    {
        $this->ensureConfigured();

        $itemName = Str::limit($order->product_name, 50, '');

        $response = $this->send(fn (PendingRequest $request): Response => $request->asForm()->post($this->baseUrl().'transaction/create', [
            'method' => self::PAYMENT_METHOD,
            'merchant_ref' => $order->code,
            'amount' => $order->price,
            'customer_name' => $order->player->name,
            'customer_email' => $this->customerEmail($order->player->name),
            'order_items' => [[
                'sku' => 'PRODUCT-'.($order->product_id ?? 0),
                'name' => $itemName,
                'price' => $order->price,
                'quantity' => 1,
            ]],
            'callback_url' => $callbackUrl,
            'return_url' => $returnUrl,
            'expired_time' => $order->expires_at->getTimestamp(),
            'signature' => $this->transactionSignature($order->code, $order->price),
        ]));

        $data = $response->json('data');

        if (! $response->successful() || $response->json('success') !== true || ! is_array($data) || ! is_string($data['reference'] ?? null)) {
            throw new TripayException('Gagal membuat transaksi Tripay: '.$this->describeError($response));
        }

        return [
            'reference' => $data['reference'],
            'checkout_url' => $data['checkout_url'] ?? null,
            'qr_url' => $data['qr_url'] ?? null,
            'qr_string' => $data['qr_string'] ?? null,
            'status' => (string) ($data['status'] ?? 'UNPAID'),
            'fee_merchant' => isset($data['fee_merchant']) ? (int) $data['fee_merchant'] : null,
        ];
    }

    /**
     * Detail transaksi langsung dari Tripay (sumber kebenaran).
     *
     * @return array<string, mixed>
     *
     * @throws TripayException
     */
    public function fetchDetail(string $reference): array
    {
        $this->ensureConfigured();

        $response = $this->send(fn (PendingRequest $request): Response => $request->get($this->baseUrl().'transaction/detail', ['reference' => $reference]));

        $data = $response->json('data');

        if (! $response->successful() || $response->json('success') !== true || ! is_array($data) || ! is_string($data['status'] ?? null)) {
            throw new TripayException("Gagal cek status {$reference}: ".$this->describeError($response));
        }

        return $data;
    }

    /**
     * X-Callback-Signature = HMAC-SHA256(isi mentah callback, private key).
     */
    public function hasValidCallbackSignature(string $rawBody, ?string $signature): bool
    {
        if (! $this->isConfigured() || ! is_string($signature) || $signature === '' || $rawBody === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, (string) $this->privateKey), strtolower($signature));
    }

    /**
     * Tripay mewajibkan email pelanggan; pemain tidak punya email, jadi dibuat dari nickname.
     */
    public function customerEmail(string $playerName): string
    {
        $localPart = Str::of($playerName)->lower()->replaceMatches('/[^a-z0-9_]/', '')->limit(40, '')->toString();

        return ($localPart !== '' ? $localPart : 'pemain').'@'.($this->customerEmailDomain ?: 'player.evertalemc.id');
    }

    private function transactionSignature(string $merchantRef, int $amount): string
    {
        return hash_hmac('sha256', $this->merchantCode.$merchantRef.$amount, (string) $this->privateKey);
    }

    /**
     * @param  callable(PendingRequest): Response  $callback
     *
     * @throws TripayException
     */
    private function send(callable $callback): Response
    {
        try {
            return $callback(Http::withToken((string) $this->apiKey)
                ->acceptJson()
                ->timeout(self::REQUEST_TIMEOUT_SECONDS));
        } catch (ConnectionException $exception) {
            throw new TripayException('Tidak bisa terhubung ke Tripay: '.$exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @throws TripayException
     */
    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new TripayException('Kunci Tripay belum diisi di .env (TRIPAY_MERCHANT_CODE, TRIPAY_API_KEY & TRIPAY_PRIVATE_KEY).');
        }
    }

    private function describeError(Response $response): string
    {
        return 'HTTP '.$response->status().' '.(string) $response->json('message');
    }

    private function baseUrl(): string
    {
        return $this->isProduction ? 'https://tripay.co.id/api/' : 'https://tripay.co.id/api-sandbox/';
    }
}
