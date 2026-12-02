<?php

namespace App;

/**
 * Jenis diskon produk: potongan Coin tetap atau persentase dari harga normal.
 */
enum DiscountType: string
{
    case Fixed = 'fixed';
    case Percent = 'percent';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Potongan Coin',
            self::Percent => 'Persen (%)',
        };
    }

    /**
     * Besar potongan dalam Coin untuk harga normal tertentu. Persen dibulatkan ke Coin terdekat.
     */
    public function discountCoins(int $normalPrice, int $value): int
    {
        $discount = match ($this) {
            self::Fixed => $value,
            self::Percent => (int) round($normalPrice * $value / 100),
        };

        return min(max($discount, 0), $normalPrice);
    }
}
