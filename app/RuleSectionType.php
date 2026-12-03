<?php

namespace App;

/**
 * Jenis bagian di halaman Rules: daftar aturan bernomor (dengan sanksi) atau teks bebas Markdown.
 */
enum RuleSectionType: string
{
    case Rules = 'rules';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Rules => 'Daftar aturan',
            self::Text => 'Teks bebas',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Rules => 'Aturan bernomor (1.1, 1.2, …), masing-masing bisa diberi sanksi.',
            self::Text => 'Paragraf atau daftar biasa, ditulis dengan Markdown. Cocok untuk sanksi berulang, mod, atau cara banding.',
        };
    }
}
