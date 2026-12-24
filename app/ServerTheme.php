<?php

namespace App;

/**
 * Warna utama website satu server. Seluruh situs publik memakai kelas gold-* (tombol, menu aktif, harga, link),
 * jadi tema cukup mengganti variabel --color-gold-* di :root; turunan warnanya dihitung dari satu warna dasar.
 * Latar gelap (ink-*) diberi sedikit tint warna yang sama.
 */
class ServerTheme
{
    /** Warna bawaan Evertale (gold-400). */
    public const DEFAULT_COLOR = '#f2c14e';

    /** Pilihan cepat di admin (label => hex), sama dengan warna aksen kartu server. */
    public const PRESETS = [
        'Emas' => '#f2c14e',
        'Merah Jackal' => '#e65454',
        'Ungu' => '#c77be6',
        'Biru Frost' => '#4cbcf5',
        'Hijau' => '#5fd068',
    ];

    /**
     * Batas terang warna dasar (HSL lightness). Tombol memakai teks gelap di atas warna utama,
     * jadi warna yang terlalu gelap / terlalu pucat disesuaikan supaya teks tetap terbaca.
     */
    private const MIN_LIGHTNESS = 0.55;

    private const MAX_LIGHTNESS = 0.75;

    /** Turunan warna: shade => [campur dengan (white|black), porsi campuran]. */
    private const SHADES = [
        200 => ['white', 0.55],
        300 => ['white', 0.32],
        400 => ['white', 0.0],
        500 => ['black', 0.1],
        600 => ['black', 0.22],
        800 => ['black', 0.6],
        900 => ['black', 0.78],
    ];

    /** Latar gelap bawaan dan porsi tint warna utama. */
    private const BACKGROUNDS = [
        'ink-700' => ['#24242f', 0.07],
        'ink-800' => ['#1a1a23', 0.06],
        'ink-900' => ['#121218', 0.05],
        'ink-950' => ['#0b0b10', 0.04],
    ];

    /**
     * @param  array{int, int, int}  $rgb  warna dasar setelah disesuaikan
     */
    private function __construct(public readonly array $rgb) {}

    /**
     * Null = pakai tampilan bawaan (tanpa override).
     */
    public static function fromHex(?string $hex): ?self
    {
        $rgb = self::parseHex($hex);

        if ($rgb === null || strtolower((string) $hex) === self::DEFAULT_COLOR) {
            return null;
        }

        return new self(self::clampLightness($rgb));
    }

    public static function isValidHex(?string $hex): bool
    {
        return self::parseHex($hex) !== null;
    }

    /**
     * Variabel CSS untuk :root.
     *
     * @return array<string, string>
     */
    public function cssVariables(): array
    {
        $variables = [];

        foreach (self::SHADES as $shade => [$target, $amount]) {
            $variables["--color-gold-{$shade}"] = self::toHex(self::mix($this->rgb, $target === 'white' ? [255, 255, 255] : [0, 0, 0], $amount));
        }

        foreach (self::BACKGROUNDS as $name => [$baseHex, $amount]) {
            $variables["--color-{$name}"] = self::toHex(self::mix(self::parseHex($baseHex), $this->rgb, $amount));
        }

        $variables['--theme-rgb'] = implode(' ', $this->rgb);

        return $variables;
    }

    /**
     * Isi <style> untuk layout publik.
     */
    public function toCss(): string
    {
        $declarations = collect($this->cssVariables())->map(fn (string $value, string $name): string => "{$name}: {$value};")->implode(' ');

        return ":root { {$declarations} }";
    }

    /**
     * @return array{int, int, int}|null
     */
    private static function parseHex(?string $hex): ?array
    {
        if (! is_string($hex) || ! preg_match('/^#([0-9a-f]{6})$/i', $hex, $matches)) {
            return null;
        }

        return array_map(hexdec(...), str_split($matches[1], 2));
    }

    /**
     * @param  array{int, int, int}  $rgb
     */
    private static function toHex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    /**
     * @param  array{int, int, int}  $from
     * @param  array{int, int, int}  $to
     * @return array{int, int, int}
     */
    private static function mix(array $from, array $to, float $amount): array
    {
        return array_map(fn (int $a, int $b): int => (int) round($a + ($b - $a) * $amount), $from, $to);
    }

    /**
     * @param  array{int, int, int}  $rgb
     * @return array{int, int, int}
     */
    private static function clampLightness(array $rgb): array
    {
        [$hue, $saturation, $lightness] = self::toHsl($rgb);

        return self::fromHsl($hue, $saturation, min(self::MAX_LIGHTNESS, max(self::MIN_LIGHTNESS, $lightness)));
    }

    /**
     * @param  array{int, int, int}  $rgb
     * @return array{float, float, float}
     */
    private static function toHsl(array $rgb): array
    {
        [$red, $green, $blue] = array_map(fn (int $channel): float => $channel / 255, $rgb);
        $max = max($red, $green, $blue);
        $min = min($red, $green, $blue);
        $lightness = ($max + $min) / 2;
        $delta = $max - $min;

        if ($delta == 0.0) {
            return [0.0, 0.0, $lightness];
        }

        $saturation = $delta / (1 - abs(2 * $lightness - 1));
        $hue = match ($max) {
            $red => fmod(($green - $blue) / $delta, 6),
            $green => ($blue - $red) / $delta + 2,
            default => ($red - $green) / $delta + 4,
        };

        return [fmod($hue * 60 + 360, 360), $saturation, $lightness];
    }

    /**
     * @return array{int, int, int}
     */
    private static function fromHsl(float $hue, float $saturation, float $lightness): array
    {
        $chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
        $x = $chroma * (1 - abs(fmod($hue / 60, 2) - 1));
        $m = $lightness - $chroma / 2;

        [$red, $green, $blue] = match (true) {
            $hue < 60 => [$chroma, $x, 0],
            $hue < 120 => [$x, $chroma, 0],
            $hue < 180 => [0, $chroma, $x],
            $hue < 240 => [0, $x, $chroma],
            $hue < 300 => [$x, 0, $chroma],
            default => [$chroma, 0, $x],
        };

        return array_map(fn (float $channel): int => (int) round(($channel + $m) * 255), [$red, $green, $blue]);
    }
}
