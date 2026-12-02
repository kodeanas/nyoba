<?php

namespace App;

/**
 * Warna banner promo. Dipakai untuk tema banner (latar, glow, teks sorotan, tombol) dan warna badge.
 * Nilai warnanya ada di resources/css/app.css ([data-tone="..."]).
 */
enum BannerTone: string
{
    case Gold = 'gold';
    case Red = 'red';
    case Amethyst = 'amethyst';
    case Emerald = 'emerald';
    case Frost = 'frost';

    public function label(): string
    {
        return match ($this) {
            self::Gold => 'Emas',
            self::Red => 'Merah',
            self::Amethyst => 'Ungu',
            self::Emerald => 'Hijau',
            self::Frost => 'Biru',
        };
    }

    /**
     * Warna contoh untuk pilihan di form admin.
     */
    public function swatch(): string
    {
        return match ($this) {
            self::Gold => '#f2c14e',
            self::Red => '#d22f35',
            self::Amethyst => '#a94fd0',
            self::Emerald => '#45b356',
            self::Frost => '#4cbcf5',
        };
    }
}
