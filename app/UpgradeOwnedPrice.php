<?php

namespace App;

/**
 * Harga rank yang sudah dimiliki saat menghitung selisih upgrade.
 */
enum UpgradeOwnedPrice: string
{
    /** Harga normal pilihan Permanen, tidak terpengaruh promo (pemain tidak dirugikan). */
    case Normal = 'normal';

    /** Harga pilihan Permanen saat ini, ikut diskon (diskon ke diskon). */
    case Current = 'current';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Harga normal',
            self::Current => 'Ikut diskon',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Normal => 'Rank yang dimiliki dihitung dengan harga normalnya. Promo rank lama tidak membuat upgrade lebih mahal.',
            self::Current => 'Rank yang dimiliki dihitung dengan harga saat ini, termasuk diskon yang sedang berjalan.',
        };
    }
}
