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

    /** Paket: gabungan beberapa produk otomatis dengan satu harga. */
    case Bundle = 'bundle';

    public function label(): string
    {
        return match ($this) {
            self::Rank => 'Rank',
            self::Currency => 'Mata uang',
            self::Item => 'Item',
            self::Cosmetic => 'Kosmetik / Tag',
            self::Bundle => 'Paket',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Rank => 'Ikon, prefix, warna, dan tingkat rank (upgrade bayar selisih).',
            self::Currency => 'Jumlah mata uang in-game, mis. $25.000 Balance.',
            self::Item => 'Gambar item dan deskripsi singkat, mis. Fishing Rod.',
            self::Cosmetic => 'Preview tag atau efek kosmetik.',
            self::Bundle => 'Gabungan beberapa produk dengan satu harga, bisa dijadwal dan dibatasi.',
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
            self::Bundle => ['image_path' => 'Gambar paket'],
            default => [],
        };
    }

    /**
     * Tipe yang sudah bisa dipilih admin.
     */
    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * @return list<self>
     */
    public static function available(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->isAvailable()));
    }
}
