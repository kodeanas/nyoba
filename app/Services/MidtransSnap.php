<?php

namespace App\Services;

use App\Exceptions\MidtransException;
use App\Models\CoinTopUp;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Klien Midtrans Snap: membuat transaksi (token popup), cek status, dan verifikasi signature notifikasi.
 * Kunci diambil dari .env (MIDTRANS_SERVER_KEY, MIDTRANS_CLIENT_KEY, MIDTRANS_IS_PRODUCTION).
 *
 * @see https://docs.midtrans.com/docs/snap-snap-integration-guide
 */
class MidtransSnap
{
    /** Metode pembayaran yang dibuka di popup Snap. Hanya QRIS. */
    public const ENABLED_PAYMENTS = ['other_qris'];

    private const REQUEST_TIMEOUT_SECONDS = 15;

    public function __construct(
        #[Config('services.midtrans.server_key')] private readonly ?string $serverKey,
        #[Config('services.midtrans.client_key')] private readonly ?string $clientKey,
        #[Config('services.midtrans.is_production')] private readonly bool $isProduction = false,
        #[Config('services.midtrans.signature_key')] private readonly ?string $signatureKey = null,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->serverKey) && filled($this->clientKey);
    }

    public function isProduction(): bool
    {
        return $this->isProduction;
    }

    public function clientKey(): ?string
    {
        return $this->clientKey;
    }

    public function snapJsUrl(): string
    {
        return $this->isProduction
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
    }

    /**
     * Token Snap dibuat di mode yang sama (Sandbox/Production) dengan kunci yang sedang dipakai.
     * Token dari mode lain tidak bisa dibuka popup ("Transaksi tidak ditemukan").
     */
    public function issuedRedirectUrl(?string $redirectUrl): bool
    {
        return is_string($redirectUrl) && str_starts_with($redirectUrl, $this->snapBaseUrl().'/');
    }

    /**
     * Buat transaksi Snap untuk top up. Waktu bayar dihitung dari sekarang sampai $topUp->expires_at.
     *
     * @return array{token: string, redirect_url: string}
     *
     * @throws MidtransException
     */
    public function createTransaction(CoinTopUp $topUp, string $finishUrl): array
    {
        $this->ensureConfigured();

        $startTime = now('Asia/Jakarta');
        $durationMinutes = max(1, (int) ceil($startTime->diffInMinutes($topUp->expires_at)));

        $response = $this->send(fn (PendingRequest $request): Response => $request->post($this->snapBaseUrl().'/snap/v1/transactions', [
            'transaction_details' => [
                'order_id' => $topUp->code,
                'gross_amount' => $topUp->price,
            ],
            'item_details' => [[
                'id' => 'coin-'.$topUp->coin_amount,
                'price' => $topUp->price,
                'quantity' => 1,
                'name' => Str::limit("{$topUp->coin_amount} Coin Evertale", 50, ''),
            ]],
            'customer_details' => [
                'first_name' => $topUp->player->name,
            ],
            'enabled_payments' => self::ENABLED_PAYMENTS,
            'expiry' => [
                'start_time' => $startTime->format('Y-m-d H:i:s O'),
                'unit' => 'minute',
                'duration' => $durationMinutes,
            ],
            'callbacks' => [
                'finish' => $finishUrl,
            ],
        ]));

        $token = $response->json('token');
        $redirectUrl = $response->json('redirect_url');

        if (! $response->successful() || ! is_string($token) || ! is_string($redirectUrl)) {
            throw new MidtransException('Gagal membuat transaksi Midtrans: '.$this->describeError($response));
        }

        return ['token' => $token, 'redirect_url' => $redirectUrl];
    }

    /**
     * Status transaksi langsung dari Midtrans (sumber kebenaran). Null bila transaksi belum ada di Midtrans
     * (pemain belum membuka/menyelesaikan popup).
     *
     * @return array<string, mixed>|null
     *
     * @throws MidtransException
     */
    public function fetchStatus(string $orderId): ?array
    {
        $this->ensureConfigured();

        $response = $this->send(fn (PendingRequest $request): Response => $request->get($this->apiBaseUrl().'/v2/'.rawurlencode($orderId).'/status'));

        if ($response->status() === 404 || (string) $response->json('status_code') === '404') {
            return null;
        }

        if (! $response->successful() || ! is_string($response->json('transaction_status'))) {
            throw new MidtransException("Gagal cek status {$orderId}: ".$this->describeError($response));
        }

        return $response->json();
    }

    /**
     * signature_key = SHA512(order_id + status_code + gross_amount + kunci). Kuncinya "Signature Secret Key"
     * bila diisi (dashboard Midtrans baru), selain itu Server Key.
     *
     * @param  array<string, mixed>  $payload
     */
    public function hasValidSignature(array $payload): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $fields = [$payload['order_id'] ?? null, $payload['status_code'] ?? null, $payload['gross_amount'] ?? null, $payload['signature_key'] ?? null];

        foreach ($fields as $field) {
            if (! is_string($field) || $field === '') {
                return false;
            }
        }

        [$orderId, $statusCode, $grossAmount, $signature] = $fields;

        return hash_equals(hash('sha512', $orderId.$statusCode.$grossAmount.($this->signatureKey ?: $this->serverKey)), strtolower($signature));
    }

    /**
     * @param  callable(PendingRequest): Response  $callback
     *
     * @throws MidtransException
     */
    private function send(callable $callback): Response
    {
        try {
            return $callback(Http::withBasicAuth((string) $this->serverKey, '')
                ->acceptJson()
                ->asJson()
                ->timeout(self::REQUEST_TIMEOUT_SECONDS));
        } catch (ConnectionException $exception) {
            throw new MidtransException('Tidak bisa terhubung ke Midtrans: '.$exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @throws MidtransException
     */
    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new MidtransException('Kunci Midtrans belum diisi di .env (MIDTRANS_SERVER_KEY & MIDTRANS_CLIENT_KEY).');
        }
    }

    private function describeError(Response $response): string
    {
        $messages = $response->json('error_messages') ?? $response->json('status_message');

        return 'HTTP '.$response->status().' '.(is_array($messages) ? implode('; ', $messages) : (string) $messages);
    }

    private function snapBaseUrl(): string
    {
        return $this->isProduction ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
    }

    private function apiBaseUrl(): string
    {
        return $this->isProduction ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }
}
