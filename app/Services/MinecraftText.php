<?php

namespace App\Services;

use Illuminate\Support\HtmlString;

/**
 * Mengubah teks berwarna Minecraft (prefix rank dari LuckPerms) menjadi HTML aman.
 * Mendukung kode legacy (&a, §l), hex (&#RRGGBB, &x&R&R&G&G&B&B) dan tag MiniMessage dasar
 * (<gold>, <#RRGGBB>, <color:...>, <gradient:...> → warna pertama, <bold>, <italic>, </...>, <reset>).
 * Semua teks di-escape; tag lain (hover, click, dll.) dibuang.
 */
class MinecraftText
{
    /** @var array<string, string> */
    public const LEGACY_COLORS = [
        '0' => '#000000', '1' => '#0000aa', '2' => '#00aa00', '3' => '#00aaaa',
        '4' => '#aa0000', '5' => '#aa00aa', '6' => '#ffaa00', '7' => '#aaaaaa',
        '8' => '#555555', '9' => '#5555ff', 'a' => '#55ff55', 'b' => '#55ffff',
        'c' => '#ff5555', 'd' => '#ff55ff', 'e' => '#ffff55', 'f' => '#ffffff',
    ];

    /** @var array<string, string> */
    public const NAMED_COLORS = [
        'black' => '0', 'dark_blue' => '1', 'dark_green' => '2', 'dark_aqua' => '3',
        'dark_red' => '4', 'dark_purple' => '5', 'gold' => '6', 'gray' => '7', 'grey' => '7',
        'dark_gray' => '8', 'dark_grey' => '8', 'blue' => '9', 'green' => 'a', 'aqua' => 'b',
        'red' => 'c', 'light_purple' => 'd', 'yellow' => 'e', 'white' => 'f',
    ];

    private const TOKEN_PATTERN = '/&x((?:&[0-9a-f]){6})|&#([0-9a-f]{6})|&([0-9a-fk-or])|<([^<>]{1,100})>/i';

    public static function toHtml(?string $text): HtmlString
    {
        $text = trim(str_replace('§', '&', (string) $text));
        $state = ['color' => null, 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false];
        $html = '';
        $offset = 0;

        preg_match_all(self::TOKEN_PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as $match) {
            $html .= self::span(substr($text, $offset, $match[0][1] - $offset), $state);
            $offset = $match[0][1] + strlen($match[0][0]);
            $state = self::applyToken($match, $state);
        }

        $html .= self::span(substr($text, $offset), $state);

        return new HtmlString(trim($html));
    }

    /**
     * Teks polos tanpa kode warna (mis. untuk atribut alt/title).
     */
    public static function toPlainText(?string $text): string
    {
        return trim(html_entity_decode(strip_tags(self::toHtml($text)->toHtml()), ENT_QUOTES | ENT_HTML5));
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $match
     * @param  array{color: ?string, bold: bool, italic: bool, underline: bool, strike: bool}  $state
     * @return array{color: ?string, bold: bool, italic: bool, underline: bool, strike: bool}
     */
    private static function applyToken(array $match, array $state): array
    {
        $reset = ['color' => null, 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false];

        if (($match[1][0] ?? '') !== '') {
            return [...$reset, 'color' => '#'.strtolower(str_replace('&', '', $match[1][0]))];
        }

        if (($match[2][0] ?? '') !== '') {
            return [...$reset, 'color' => '#'.strtolower($match[2][0])];
        }

        if (($match[3][0] ?? '') !== '') {
            $code = strtolower($match[3][0]);

            return match (true) {
                isset(self::LEGACY_COLORS[$code]) => [...$reset, 'color' => self::LEGACY_COLORS[$code]],
                $code === 'l' => [...$state, 'bold' => true],
                $code === 'o' => [...$state, 'italic' => true],
                $code === 'n' => [...$state, 'underline' => true],
                $code === 'm' => [...$state, 'strike' => true],
                $code === 'r' => $reset,
                default => $state,
            };
        }

        return self::applyMiniMessageTag(strtolower(trim($match[4][0])), $state, $reset);
    }

    /**
     * @param  array{color: ?string, bold: bool, italic: bool, underline: bool, strike: bool}  $state
     * @param  array{color: ?string, bold: bool, italic: bool, underline: bool, strike: bool}  $reset
     * @return array{color: ?string, bold: bool, italic: bool, underline: bool, strike: bool}
     */
    private static function applyMiniMessageTag(string $tag, array $state, array $reset): array
    {
        if ($tag === 'reset' || $tag === 'r') {
            return $reset;
        }

        if (str_starts_with($tag, '/')) {
            return match (substr($tag, 1)) {
                'b', 'bold' => [...$state, 'bold' => false],
                'i', 'em', 'italic' => [...$state, 'italic' => false],
                'u', 'underlined' => [...$state, 'underline' => false],
                'st', 'strikethrough' => [...$state, 'strike' => false],
                default => [...$state, 'color' => null],
            };
        }

        $color = self::miniMessageColor($tag);

        if ($color !== null) {
            return [...$state, 'color' => $color];
        }

        return match ($tag) {
            'b', 'bold' => [...$state, 'bold' => true],
            'i', 'em', 'italic' => [...$state, 'italic' => true],
            'u', 'underlined' => [...$state, 'underline' => true],
            'st', 'strikethrough' => [...$state, 'strike' => true],
            default => $state,
        };
    }

    private static function miniMessageColor(string $tag): ?string
    {
        if (preg_match('/^(?:(?:color|colour|c):)?(#[0-9a-f]{6})$/', $tag, $hex)) {
            return $hex[1];
        }

        if (preg_match('/^(?:color|colour|c):([a-z_]+)$/', $tag, $named)) {
            $tag = $named[1];
        }

        if (isset(self::NAMED_COLORS[$tag])) {
            return self::LEGACY_COLORS[self::NAMED_COLORS[$tag]];
        }

        if (preg_match('/^(?:gradient|transition):([^:]+)/', $tag, $gradient)) {
            return self::miniMessageColor($gradient[1]);
        }

        return null;
    }

    /**
     * @param  array{color: ?string, bold: bool, italic: bool, underline: bool, strike: bool}  $state
     */
    private static function span(string $text, array $state): string
    {
        if ($text === '') {
            return '';
        }

        $styles = array_filter([
            $state['color'] ? 'color:'.$state['color'] : null,
            $state['bold'] ? 'font-weight:700' : null,
            $state['italic'] ? 'font-style:italic' : null,
            $state['underline'] || $state['strike'] ? 'text-decoration:'.trim(($state['underline'] ? 'underline ' : '').($state['strike'] ? 'line-through' : '')) : null,
        ]);

        $escaped = e($text);

        return $styles === [] ? $escaped : '<span style="'.implode(';', $styles).'">'.$escaped.'</span>';
    }
}
