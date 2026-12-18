<?php

namespace App;

use App\Models\Setting;
use App\Services\MidtransSnap;
use App\Services\Tripay;

/**
 * Penyedia pembayaran pesanan (QRIS). Yang dipakai untuk checkout baru dipilih admin di Global Setting;
 * pesanan lama tetap dicek ke penyedia tempat ia dibuat.
 */
enum PaymentGateway: string
{
    case Midtrans = 'midtrans';
    case Tripay = 'tripay';

    /**
     * Penyedia untuk checkout baru (Global Setting → Pembayaran). Bawaan Midtrans.
     */
    public static function active(): self
    {
        return self::tryFrom((string) Setting::get(Setting::PAYMENT_GATEWAY)) ?? self::Midtrans;
    }

    public function label(): string
    {
        return match ($this) {
            self::Midtrans => 'Midtrans',
            self::Tripay => 'Tripay',
        };
    }

    public function isConfigured(): bool
    {
        return match ($this) {
            self::Midtrans => app(MidtransSnap::class)->isConfigured(),
            self::Tripay => app(Tripay::class)->isConfigured(),
        };
    }

    public function isProduction(): bool
    {
        return match ($this) {
            self::Midtrans => app(MidtransSnap::class)->isProduction(),
            self::Tripay => app(Tripay::class)->isProduction(),
        };
    }

    /**
     * Mode kunci yang sedang dipakai: "production" atau "sandbox".
     */
    public function mode(): string
    {
        return $this->isProduction() ? 'production' : 'sandbox';
    }

    /**
     * URL yang dipanggil server penyedia saat status pembayaran berubah.
     */
    public function callbackUrl(): string
    {
        return match ($this) {
            self::Midtrans => route('midtrans.notification'),
            self::Tripay => route('tripay.callback'),
        };
    }

    /**
     * Letak isian URL callback di dashboard penyedia.
     */
    public function callbackSettingHint(): string
    {
        return match ($this) {
            self::Midtrans => 'Dashboard Midtrans → Settings → Configuration → Payment Notification URL',
            self::Tripay => 'Dashboard Tripay → Merchant → Opsi → Edit → URL Callback',
        };
    }

    /**
     * Nama variabel .env yang wajib diisi.
     *
     * @return list<string>
     */
    public function requiredEnvKeys(): array
    {
        return match ($this) {
            self::Midtrans => ['MIDTRANS_SERVER_KEY', 'MIDTRANS_CLIENT_KEY', 'MIDTRANS_IS_PRODUCTION'],
            self::Tripay => ['TRIPAY_MERCHANT_CODE', 'TRIPAY_API_KEY', 'TRIPAY_PRIVATE_KEY', 'TRIPAY_IS_PRODUCTION'],
        };
    }
}
