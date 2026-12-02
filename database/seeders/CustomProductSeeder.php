<?php

namespace Database\Seeders;

use App\CustomFieldType;
use App\FulfillmentMode;
use App\Models\Server;
use Illuminate\Database\Seeder;

/**
 * Produk custom (bayar → dapat kode → kirim ke WhatsApp admin → admin proses).
 * Hanya membuat produk yang belum ada (firstOrCreate), jadi perubahan dari panel admin tidak tertimpa.
 */
class CustomProductSeeder extends Seeder
{
    public function run(): void
    {
        $server = Server::query()->where('slug', 'evertalemc')->firstOrFail();

        $noteField = ['key' => 'catatan', 'label' => 'Catatan untuk admin', 'type' => CustomFieldType::Textarea->value, 'required' => false, 'placeholder' => 'Opsional'];

        $products = [
            'tags' => [
                'slug' => 'custom-tag', 'name' => 'Custom Tag', 'price_coins' => 50, 'sort_order' => 100,
                'short_description' => 'Tulis tag dan warnamu sendiri, admin yang pasangkan.',
                'benefits' => ['Teks tag bebas (sesuai aturan server)', 'Warna sesuai pilihanmu', 'Permanen di chat & tab list'],
                'type_attributes' => ['tag_text' => '[Custom]', 'color' => '#f2c14e'],
                'custom_fields' => [
                    ['key' => 'teks-tag', 'label' => 'Teks tag', 'type' => CustomFieldType::Text->value, 'required' => true, 'placeholder' => '[NamaKamu]'],
                    ['key' => 'warna', 'label' => 'Warna', 'type' => CustomFieldType::Color->value, 'required' => true, 'placeholder' => null],
                    $noteField,
                ],
            ],
            'rank' => [
                'slug' => 'custom-rank', 'name' => 'Custom Rank', 'price_coins' => 500, 'sort_order' => 100,
                'short_description' => 'Rank dengan nama dan warna prefix buatanmu sendiri.',
                'benefits' => ['Nama rank bebas (sesuai aturan server)', 'Warna prefix sesuai pilihanmu', 'Benefit setara rank tertinggi', 'Permanen'],
                'type_attributes' => ['tier' => 7, 'color' => '#ff6b6b', 'icon_path' => null, 'prefix_path' => null],
                'custom_fields' => [
                    ['key' => 'nama-rank', 'label' => 'Nama rank', 'type' => CustomFieldType::Text->value, 'required' => true, 'placeholder' => 'mis. Naga'],
                    ['key' => 'warna-prefix', 'label' => 'Warna prefix', 'type' => CustomFieldType::Color->value, 'required' => true, 'placeholder' => null],
                    $noteField,
                ],
            ],
            'fishing-rod' => [
                'slug' => 'custom-rod', 'name' => 'Custom Rod', 'price_coins' => 150, 'sort_order' => 100,
                'short_description' => 'Joran dengan nama dan enchant pilihanmu sendiri.',
                'benefits' => ['Nama joran bebas', 'Enchant sesuai permintaan (disetujui admin)', 'Tidak hilang saat mati'],
                'type_attributes' => ['rarity' => 'Legendary', 'enchantments' => [], 'image_path' => null],
                'custom_fields' => [
                    ['key' => 'nama-joran', 'label' => 'Nama joran', 'type' => CustomFieldType::Text->value, 'required' => true, 'placeholder' => 'mis. Pemburu Paus'],
                    ['key' => 'enchant-yang-diinginkan', 'label' => 'Enchant yang diinginkan', 'type' => CustomFieldType::Textarea->value, 'required' => true, 'placeholder' => 'mis. Lure III, Mending'],
                    $noteField,
                ],
            ],
        ];

        foreach ($products as $categorySlug => $product) {
            $category = $server->productCategories()->where('slug', $categorySlug)->first();

            $category?->products()->firstOrCreate(
                ['slug' => $product['slug']],
                [
                    ...$product,
                    'is_active' => true,
                    'fulfillment_mode' => FulfillmentMode::Manual,
                    'delivery_commands' => [],
                ],
            );
        }
    }
}
