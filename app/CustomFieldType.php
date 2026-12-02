<?php

namespace App;

/**
 * Jenis isian form produk custom yang diatur admin (mis. "Teks tag" = Text, "Warna" = Color).
 */
enum CustomFieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Color = 'color';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Teks singkat',
            self::Textarea => 'Teks panjang',
            self::Color => 'Warna',
        };
    }

    /**
     * Aturan validasi isian pemain untuk jenis ini.
     *
     * @return list<string>
     */
    public function valueRules(): array
    {
        return match ($this) {
            self::Text => ['string', 'max:60'],
            self::Textarea => ['string', 'max:500'],
            self::Color => ['string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        };
    }
}
