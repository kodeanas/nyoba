<?php

namespace Tests\Unit;

use App\Services\MinecraftText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MinecraftTextTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function prefixProvider(): array
    {
        return [
            'legacy ampersand' => ['&6[VIP] ', '<span style="color:#ffaa00">[VIP]</span>'],
            'legacy section sign + bold' => ['§c§lADMIN', '<span style="color:#ff5555;font-weight:700">ADMIN</span>'],
            'hex ampersand' => ['&#ff8800Owner', '<span style="color:#ff8800">Owner</span>'],
            'hex bungee' => ['&x&f&f&0&0&0&0Red', '<span style="color:#ff0000">Red</span>'],
            'minimessage named' => ['<gold>Gold</gold> plain', '<span style="color:#ffaa00">Gold</span> plain'],
            'minimessage hex' => ['<#00ff00>Green', '<span style="color:#00ff00">Green</span>'],
            'minimessage gradient uses first color' => ['<gradient:#112233:#445566>Grad</gradient>', '<span style="color:#112233">Grad</span>'],
            'unknown tags are dropped' => ['<hover:show_text:x>Hi', 'Hi'],
            'html-like tags are dropped' => ['&c<script>alert(1)</script>', '<span style="color:#ff5555">alert(1)</span>'],
            'special characters are escaped' => ['&ca < b & "q"', '<span style="color:#ff5555">a &lt; b &amp; &quot;q&quot;</span>'],
            'empty' => ['', ''],
        ];
    }

    #[DataProvider('prefixProvider')]
    public function test_prefix_is_converted_to_safe_html(string $input, string $expected): void
    {
        $this->assertSame($expected, MinecraftText::toHtml($input)->toHtml());
    }

    public function test_plain_text_strips_all_formatting(): void
    {
        $this->assertSame('[VIP]', MinecraftText::toPlainText('&6&l[VIP] '));
    }
}
