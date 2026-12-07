<?php

namespace App;

use App\Models\CoinPackage;
use App\Models\Setting;

/**
 * Top up Coin jumlah custom: pemain mengetik jumlah Coin, harganya kurs tetap. Batas total bayar (Rupiah) diatur admin;
 * kosong = bawaan (min Rp5.000, maks Rp10.000.000 — batas QRIS per transaksi).
 */
final readonly class CustomCoinTopUp
{
    /** Kurs top up custom: 1 Coin = Rp1.000. */
    public const PRICE_PER_COIN = 1_000;

    public const DEFAULT_MIN_PRICE = 5_000;

    public const DEFAULT_MAX_PRICE = CoinPackage::MAX_PRICE;

    /** Nama yang tercatat di riwayat top up. */
    public const PACKAGE_NAME = 'Jumlah custom';

    public function __construct(
        public bool $isEnabled,
        public int $minPrice,
        public int $maxPrice,
    ) {}

    public static function current(): self
    {
        $minPrice = (int) (Setting::get(Setting::CUSTOM_TOPUP_MIN_PRICE) ?? self::DEFAULT_MIN_PRICE);
        $maxPrice = (int) (Setting::get(Setting::CUSTOM_TOPUP_MAX_PRICE) ?? self::DEFAULT_MAX_PRICE);

        return new self(
            isEnabled: Setting::get(Setting::CUSTOM_TOPUP_ENABLED, '1') === '1',
            minPrice: $minPrice,
            maxPrice: $maxPrice,
        );
    }

    /**
     * Coin paling sedikit yang boleh dibeli (harganya tidak di bawah batas minimal).
     */
    public function minCoins(): int
    {
        return max(1, (int) ceil($this->minPrice / self::PRICE_PER_COIN));
    }

    /**
     * Coin paling banyak yang boleh dibeli (harganya tidak melewati batas maksimal).
     */
    public function maxCoins(): int
    {
        return intdiv($this->maxPrice, self::PRICE_PER_COIN);
    }

    public function priceFor(int $coins): int
    {
        return $coins * self::PRICE_PER_COIN;
    }

    /**
     * Bisa dipakai pemain: nyala dan rentang jumlahnya masuk akal.
     */
    public function isAvailable(): bool
    {
        return $this->isEnabled && $this->minCoins() <= $this->maxCoins();
    }
}
