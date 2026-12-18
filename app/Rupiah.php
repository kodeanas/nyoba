<?php

namespace App;

/**
 * Format nominal Rupiah untuk tampilan, mis. 150000 → "Rp150.000".
 */
final class Rupiah
{
    public static function format(int|float $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }
}
