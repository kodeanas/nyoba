<?php

namespace Database\Seeders;

use App\DiscountType;
use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use Illuminate\Database\Seeder;

/**
 * Katalog store EvertaleMC. Harga, benefit, dan command masih CONTOH — ganti lewat panel admin / sesuaikan plugin server.
 * Aman dijalankan ulang (updateOrCreate berdasarkan slug).
 */
class StoreCatalogSeeder extends Seeder
{
    /**
     * true = hanya membuat kategori/produk yang belum ada; yang sudah ada (mungkin sudah diedit admin) tidak diubah.
     */
    public bool $onlyMissing = false;

    public function run(): void
    {
        $server = Server::query()->where('slug', 'evertalemc')->firstOrFail();

        $categories = [
            ['slug' => 'balance', 'name' => 'Balance', 'icon' => 'coins', 'display_type' => ProductDisplayType::Currency, 'description' => 'Mata uang in-game EvertaleMC untuk belanja di shop, lelang, dan jual-beli antar pemain.'],
            ['slug' => 'rank', 'name' => 'Rank', 'icon' => 'crown', 'display_type' => ProductDisplayType::Rank, 'description' => 'Rank berlaku permanen dan berlaku di semua mode. Upgrade kapan saja — cukup bayar selisihnya.'],
            ['slug' => 'tags', 'name' => 'Tags', 'icon' => 'tag', 'display_type' => ProductDisplayType::Cosmetic, 'description' => 'Tag di samping nama kamu di chat dan tab list. Ganti tag kapan saja dengan /tags.'],
            ['slug' => 'fishing-rod', 'name' => 'Fishing Rod', 'icon' => 'fishing-rod', 'display_type' => ProductDisplayType::Item, 'description' => 'Pancingan custom dengan enchant khusus. Tidak bisa rusak dan tetap ada setelah mati.'],
        ];

        foreach ($categories as $sortOrder => $category) {
            ProductCategory::query()->{$this->onlyMissing ? 'firstOrCreate' : 'updateOrCreate'}(
                ['server_id' => $server->id, 'slug' => $category['slug']],
                [...$category, 'sort_order' => $sortOrder + 1, 'is_active' => true],
            );
        }

        $this->seedBalancePackages($server);
        $this->seedRanks($server);
        $this->seedTags($server);
        $this->seedFishingRods($server);

        $this->call(CustomProductSeeder::class);
    }

    private function seedBalancePackages(Server $server): void
    {
        $packages = [
            ['slug' => 'kantong', 'name' => 'Kantong', 'amount' => 25000, 'price_coins' => 10, 'badge' => null,
                'short_description' => 'Modal awal buat beli alat dan bibit pertama.'],
            ['slug' => 'peti', 'name' => 'Peti', 'amount' => 70000, 'price_coins' => 25, 'badge' => null,
                'short_description' => 'Cukup untuk membangun rumah dan farm sederhana.'],
            ['slug' => 'brankas', 'name' => 'Brankas', 'amount' => 150000, 'price_coins' => 50, 'badge' => 'Terlaris',
                'short_description' => 'Pilihan favorit buat ikut lelang dan beli spawner.'],
            ['slug' => 'harta-karun', 'name' => 'Harta Karun', 'amount' => 320000, 'price_coins' => 100, 'badge' => null,
                'short_description' => 'Saldo besar untuk jadi sultan di market.'],
        ];

        foreach ($packages as $sortOrder => $package) {
            $this->upsertProduct($server, 'balance', $package['slug'], [
                'name' => $package['name'],
                'price_coins' => $package['price_coins'],
                'badge' => $package['badge'],
                'short_description' => $package['short_description'],
                'benefits' => [
                    'Saldo $'.number_format($package['amount'], 0, ',', '.').' masuk ke /balance',
                    'Bisa dipakai di shop, /ah (lelang), dan /pay',
                    'Masuk otomatis dalam 1 menit setelah pembelian',
                ],
                'type_attributes' => ['amount' => $package['amount']],
                'delivery_commands' => ["eco give {player} {$package['amount']}"],
                'sort_order' => $sortOrder + 1,
            ]);
        }
    }

    private function seedRanks(Server $server): void
    {
        /** Rank berbayar sesuai urutan di diskusi/brief/Rank Prefix. Harga normal, semua sedang diskon 25%. Everie gratis, tidak dijual. Benefit bertingkat (rank atas dapat semua benefit rank di bawahnya). */
        $ranks = [
            [
                'slug' => 'noctis', 'name' => 'Noctis', 'price_coins' => 40, 'color' => '#7fc896', 'badge' => null,
                'short_description' => 'Rank pertama untuk mulai petualangan dengan gaya.',
                'benefits' => ['Prefix [NOCTIS] di chat & tab', 'Kit Noctis setiap 3 hari', '2 /sethome', '/craft (crafting table portable)', 'Warna chat hijau'],
            ],
            [
                'slug' => 'crescent', 'name' => 'Crescent', 'price_coins' => 100, 'color' => '#6b95f0', 'badge' => null,
                'short_description' => 'Lebih banyak home dan akses ender chest dari mana saja.',
                'benefits' => ['Semua benefit Noctis', 'Prefix [CRESCENT]', 'Kit Crescent setiap 3 hari', '4 /sethome', '/enderchest', '/nick'],
            ],
            [
                'slug' => 'lunaris', 'name' => 'Lunaris', 'price_coins' => 200, 'color' => '#f8d045', 'badge' => 'Terlaris',
                'short_description' => 'Rank paling populer — perbaiki alat dan terbang di lobby.',
                'benefits' => ['Semua benefit Crescent', 'Prefix [LUNARIS]', 'Kit Lunaris setiap 2 hari', '6 /sethome', '/repair setiap 1 jam', '/fly di lobby'],
            ],
            [
                'slug' => 'selene', 'name' => 'Selene', 'price_coins' => 280, 'color' => '#f2a13a', 'badge' => null,
                'short_description' => 'Kembali ke titik kematian dan pakai workbench apa pun.',
                'benefits' => ['Semua benefit Lunaris', 'Prefix [SELENE]', 'Kit Selene setiap 2 hari', '8 /sethome', '/back setelah mati', '/anvil & /grindstone portable'],
            ],
            [
                'slug' => 'moonveil', 'name' => 'Moonveil', 'price_coins' => 340, 'color' => '#e27fc4', 'badge' => null,
                'short_description' => 'Simpan XP tanpa batas dan tampil beda di chat.',
                'benefits' => ['Semua benefit Selene', 'Prefix [MOONVEIL]', 'Kit Moonveil setiap hari', '10 /sethome', 'XP tidak hilang saat mati', 'Warna & format chat custom'],
            ],
            [
                'slug' => 'eclipsion', 'name' => 'Eclipsion', 'price_coins' => 400, 'color' => '#9a5cff', 'badge' => null,
                'short_description' => 'Rank tertinggi — semua perks terbuka, jadi legenda server.',
                'benefits' => ['Semua benefit Moonveil', 'Prefix eksklusif [ECLIPSION]', 'Kit Eclipsion setiap hari', '15 /sethome', '/fly di semua dunia survival', 'Slot prioritas saat server penuh'],
            ],
        ];

        foreach ($ranks as $tier => $rank) {
            $this->upsertProduct($server, 'rank', $rank['slug'], [
                'name' => $rank['name'],
                'price_coins' => $rank['price_coins'],
                'discount_type' => DiscountType::Percent,
                'discount_value' => 25,
                'badge' => $rank['badge'],
                'short_description' => $rank['short_description'],
                'benefits' => $rank['benefits'],
                'type_attributes' => [
                    'tier' => $tier + 1,
                    'color' => $rank['color'],
                    'icon_path' => "images/ranks/{$rank['slug']}-icon.png",
                    'prefix_path' => "images/ranks/{$rank['slug']}-prefix.png",
                ],
                'delivery_commands' => ["lp user {player} parent set {$rank['slug']}"],
                'sort_order' => $tier + 1,
            ]);
        }
    }

    private function seedTags(Server $server): void
    {
        /** Tag kosmetik: teks + warna tampil (preview di store). */
        $tags = [
            ['slug' => 'santuy', 'name' => 'Santuy', 'text' => '[Santuy]', 'color' => '#5eead4', 'price_coins' => 8, 'badge' => null, 'short_description' => 'Buat kamu yang main tanpa beban.'],
            ['slug' => 'gg', 'name' => 'GG', 'text' => '[GG]', 'color' => '#6fd07a', 'price_coins' => 8, 'badge' => null, 'short_description' => 'Good game, selalu sportif.'],
            ['slug' => 'pro', 'name' => 'Pro', 'text' => '[Pro]', 'color' => '#6b95f0', 'price_coins' => 12, 'badge' => null, 'short_description' => 'Tunjukkan skill kamu di atas rata-rata.'],
            ['slug' => 'builder', 'name' => 'Builder', 'text' => '[Builder]', 'color' => '#f2a13a', 'price_coins' => 12, 'badge' => null, 'short_description' => 'Untuk arsitek bangunan megah.'],
            ['slug' => 'wibu', 'name' => 'Wibu', 'text' => '[Wibu]', 'color' => '#e27fc4', 'price_coins' => 15, 'badge' => 'Baru', 'short_description' => 'Nakama sejati, bangga dengan hobinya.'],
            ['slug' => 'mancing-mania', 'name' => 'Mancing Mania', 'text' => '[Mancing Mania]', 'color' => '#4cbcf5', 'price_coins' => 15, 'badge' => null, 'short_description' => 'Cocok dipasang bareng Fishing Rod custom.'],
            ['slug' => 'legend', 'name' => 'Legend', 'text' => '[Legend]', 'color' => '#c77be6', 'price_coins' => 20, 'badge' => 'Terlaris', 'short_description' => 'Tag paling dicari pemain lama.'],
            ['slug' => 'sultan', 'name' => 'Sultan', 'text' => '[Sultan]', 'color' => '#f2c14e', 'price_coins' => 25, 'badge' => null, 'short_description' => 'Saldo tebal, gaya juga harus tebal.'],
        ];

        foreach ($tags as $sortOrder => $tag) {
            $this->upsertProduct($server, 'tags', $tag['slug'], [
                'name' => $tag['name'],
                'price_coins' => $tag['price_coins'],
                'badge' => $tag['badge'],
                'short_description' => $tag['short_description'],
                'benefits' => [
                    "Tag {$tag['text']} di chat & tab list",
                    'Permanen, bisa ganti-ganti tag dengan /tags',
                    'Berlaku di semua mode EvertaleMC',
                ],
                'type_attributes' => ['tag_text' => $tag['text'], 'color' => $tag['color']],
                'delivery_commands' => ["lp user {player} permission set deluxetags.tag.{$tag['slug']} true"],
                'sort_order' => $sortOrder + 1,
            ]);
        }
    }

    private function seedFishingRods(Server $server): void
    {
        /** Item custom. image_path masih kosong — upload gambar lewat admin nanti. */
        $rods = [
            [
                'slug' => 'joran-nelayan', 'name' => 'Joran Nelayan', 'rarity' => 'Rare', 'price_coins' => 20, 'badge' => null,
                'short_description' => 'Pancingan andal untuk nelayan pemula.',
                'enchantments' => ['Lure II', 'Unbreaking III'],
                'benefits' => ['Lure II & Unbreaking III', 'Peluang treasure +5%', 'Tidak hilang saat mati'],
            ],
            [
                'slug' => 'joran-badai', 'name' => 'Joran Badai', 'rarity' => 'Epic', 'price_coins' => 45, 'badge' => 'Terlaris',
                'short_description' => 'Ikan langka lebih sering nyangkut, apalagi saat hujan.',
                'enchantments' => ['Lure III', 'Luck of the Sea II', 'Unbreaking III'],
                'benefits' => ['Lure III & Luck of the Sea II', 'Peluang treasure +15%', 'Bonus ikan langka saat hujan', 'Tidak hilang saat mati'],
            ],
            [
                'slug' => 'joran-leviathan', 'name' => 'Joran Leviathan', 'rarity' => 'Legendary', 'price_coins' => 90, 'badge' => null,
                'short_description' => 'Joran legendaris dengan peluang menarik Leviathan Chest.',
                'enchantments' => ['Lure III', 'Luck of the Sea III', 'Mending'],
                'benefits' => ['Lure III, Luck of the Sea III & Mending', 'Peluang treasure +30%', 'Peluang dapat Leviathan Chest', 'Partikel ombak saat memancing', 'Tidak hilang saat mati'],
            ],
        ];

        foreach ($rods as $sortOrder => $rod) {
            $this->upsertProduct($server, 'fishing-rod', $rod['slug'], [
                'name' => $rod['name'],
                'price_coins' => $rod['price_coins'],
                'badge' => $rod['badge'],
                'short_description' => $rod['short_description'],
                'benefits' => $rod['benefits'],
                'type_attributes' => [
                    'rarity' => $rod['rarity'],
                    'enchantments' => $rod['enchantments'],
                    'image_path' => null,
                ],
                'delivery_commands' => ["customrod give {player} {$rod['slug']}"],
                'sort_order' => $sortOrder + 1,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertProduct(Server $server, string $categorySlug, string $productSlug, array $attributes): void
    {
        $category = $server->productCategories()->where('slug', $categorySlug)->firstOrFail();

        $category->products()->{$this->onlyMissing ? 'firstOrCreate' : 'updateOrCreate'}(
            ['slug' => $productSlug],
            ['is_active' => true, 'duration_days' => null, 'discount_type' => null, 'discount_value' => null, ...$attributes],
        );
    }
}
