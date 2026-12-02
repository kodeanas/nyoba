<?php

namespace App;

/**
 * Tipe tampilan kategori produk. Menentukan kolom khusus produk di admin dan bentuk kartu di store.
 */
enum ProductDisplayType: string
{
    case Rank = 'rank';
    case Currency = 'currency';
    case Item = 'item';
    case Cosmetic = 'cosmetic';

    /** Disiapkan untuk paket isi banyak produk — belum dikembangkan. */
    case Bundle = 'bundle';

    public function label(): string
    {
        return match ($this) {
            self::Rank => 'Rank',
            self::Currency => 'Mata uang',
            self::Item => 'Item',
            self::Cosmetic => 'Kosmetik / Tag',
            self::Bundle => 'Bundle',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Rank => 'Ikon, prefix, warna, dan tingkat rank (upgrade bayar selisih).',
            self::Currency => 'Jumlah mata uang in-game, mis. $25.000 Balance.',
            self::Item => 'Gambar item dan deskripsi singkat, mis. Fishing Rod.',
            self::Cosmetic => 'Preview tag atau efek kosmetik.',
            self::Bundle => 'Paket berisi beberapa produk sekaligus.',
        };
    }

    /**
     * Gambar yang di-upload untuk tipe ini: key di type_attributes => label form.
     *
     * @return array<string, string>
     */
    public function imageFields(): array
    {
        return match ($this) {
            self::Rank => ['icon_path' => 'Ikon rank', 'prefix_path' => 'Gambar prefix'],
            self::Item => ['image_path' => 'Gambar item'],
            default => [],
        };
    }

    /**
     * Tipe yang sudah bisa dipilih admin. Bundle disiapkan tapi belum tersedia.
     */
    public function isAvailable(): bool
    {
        return $this !== self::Bundle;
    }

    /**
     * @return list<self>
     */
    public static function available(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->isAvailable()));
    }
}
