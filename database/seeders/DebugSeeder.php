<?php

namespace Database\Seeders;

use App\CommentStatus;
use App\CustomFieldType;
use App\DiscountType;
use App\Models\CoinPackage;
use App\Models\CoinTopUp;
use App\Models\Like;
use App\Models\MinecraftPlayer;
use App\Models\NewsComment;
use App\Models\NewsCommentReport;
use App\Models\NewsPost;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\Models\VoteSite;
use App\Models\WebBridgeSnapshot;
use App\ProductDisplayType;
use App\TopUpStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Data debug lengkap untuk mencoba semua halaman: admin, katalog, banner, berita + komentar + like, situs vote,
 * pemain dengan top up & pesanan berbagai status (lewat alur asli, jadi saldo & mutasi Coin konsisten),
 * dan snapshot plugin (online + top saldo).
 *
 * Jalankan: php artisan db:seed --class=DebugSeeder
 *
 * Aman dijalankan ulang: katalog yang belum ada dibuat, yang sudah ada tidak diubah (editan admin aman),
 * data pemain/pesanan dilewati bila pemain debug sudah ada. Snapshot plugin selalu diperbarui ke "sekarang".
 */
class DebugSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'debug@evertale.test';

    public const ADMIN_PASSWORD = 'password';

    /** @var list<array{name: string, edition: string, rank: ?string, prefix: ?string}> */
    private const PLAYERS = [
        ['name' => 'NalaBlu', 'edition' => 'java', 'rank' => 'noctis', 'prefix' => '&5[NOCTIS]'],
        ['name' => 'RizkyPvP', 'edition' => 'java', 'rank' => 'crescent', 'prefix' => '&e[CRESCENT]'],
        ['name' => 'DewiBuilds', 'edition' => 'java', 'rank' => 'selene', 'prefix' => '&b[SELENE]'],
        ['name' => '.chesiremate', 'edition' => 'bedrock', 'rank' => 'everie', 'prefix' => '&7[EVERIE]'],
        ['name' => 'FajarMC', 'edition' => 'java', 'rank' => 'lunaris', 'prefix' => '&9[LUNARIS]'],
        ['name' => '.AyuChan', 'edition' => 'bedrock', 'rank' => 'everie', 'prefix' => '&7[EVERIE]'],
        ['name' => 'Kael_ID', 'edition' => 'java', 'rank' => 'helper', 'prefix' => '&b[HELPER]'],
        ['name' => 'BudiCraft', 'edition' => 'java', 'rank' => 'builder', 'prefix' => '&a&l[BUILDER]'],
    ];

    public function run(): void
    {
        if (app()->isProduction() && ! $this->command?->confirm('Ini PRODUCTION. Isi database dengan data debug (termasuk admin '.self::ADMIN_EMAIL.' berpassword "'.self::ADMIN_PASSWORD.'")?', false)) {
            $this->command?->warn('DebugSeeder dibatalkan.');

            return;
        }

        $this->seedAdmin();
        $this->seedContent();
        $this->seedSettings();
        $this->seedVoteSites();

        $players = $this->seedPlayersWithActivity();
        $this->seedComments($players);
        $this->seedPluginSnapshots();

        $this->command?->info('Data debug siap. Login admin: '.self::ADMIN_EMAIL.' / '.self::ADMIN_PASSWORD);
        $this->command?->warn('Snapshot plugin dibuat "sekarang": server tampil Online selama 3 menit, lalu Offline. Jalankan ulang seeder untuk menyegarkan.');
    }

    private function seedAdmin(): void
    {
        User::query()->firstOrCreate(
            ['email' => self::ADMIN_EMAIL],
            ['name' => 'Debug Admin', 'password' => self::ADMIN_PASSWORD],
        );
    }

    /**
     * Katalog store selalu lengkap: kategori/produk yang belum ada dibuat, yang sudah ada (editan admin) tidak diubah.
     */
    private function seedContent(): void
    {
        $this->call(ServerSeeder::class);

        $catalog = $this->container->make(StoreCatalogSeeder::class);
        $catalog->onlyMissing = true;
        $catalog->setContainer($this->container);

        if ($this->command) {
            $catalog->setCommand($this->command);
        }

        $catalog->__invoke();

        $this->seedEdgeCaseProducts();

        $this->call([
            PromoBannerSeeder::class,
            NewsPostSeeder::class,
            CoinPackageSeeder::class,
            RuleSectionSeeder::class,
        ]);
    }

    /**
     * Produk & kategori untuk menguji tampilan dan aturan khusus: diskon fixed/persen, rank berdurasi,
     * nama & benefit panjang, produk nonaktif, dan kategori nonaktif. Hanya dibuat bila slug-nya belum ada.
     */
    private function seedEdgeCaseProducts(): void
    {
        $evertale = $this->evertale();
        $category = fn (string $slug): ?ProductCategory => $evertale->productCategories()->where('slug', $slug)->first();

        $products = [
            'rank' => [
                'slug' => 'vip-30-hari', 'name' => 'VIP 30 Hari', 'price_coins' => 60, 'duration_days' => 30,
                'discount_type' => DiscountType::Fixed, 'discount_value' => 15, 'badge' => 'Terbatas', 'sort_order' => 50,
                'short_description' => 'Rank sementara — berakhir otomatis setelah 30 hari.',
                'benefits' => ['Prefix [VIP] selama 30 hari', '/fly di lobby', '3 /sethome'],
                'type_attributes' => ['tier' => 1, 'color' => '#4cbcf5', 'icon_path' => null, 'prefix_path' => null],
                'delivery_commands' => ['lp user {player} parent addtemp vip 30d'],
            ],
            'balance' => [
                'slug' => 'karung-promo', 'name' => 'Karung Promo', 'price_coins' => 40, 'badge' => 'Promo', 'sort_order' => 50,
                'discount_type' => DiscountType::Percent, 'discount_value' => 50,
                'short_description' => 'Paket promo setengah harga, hanya minggu ini.',
                'benefits' => ['Saldo $120.000 masuk ke /balance', 'Diskon 50%'],
                'type_attributes' => ['amount' => 120000],
                'delivery_commands' => ['eco give {player} 120000'],
            ],
            'fishing-rod' => [
                'slug' => 'joran-sang-penjaga-samudra-abadi', 'name' => 'Joran Sang Penjaga Samudra Abadi dari Kedalaman Utara',
                'price_coins' => 9999, 'sort_order' => 50,
                'short_description' => 'Produk dengan nama, harga, dan daftar benefit yang sangat panjang untuk menguji tata letak kartu dan halaman detail di berbagai ukuran layar.',
                'benefits' => ['Lure III', 'Luck of the Sea III', 'Mending', 'Unbreaking III', 'Peluang treasure +50%', 'Partikel ombak', 'Suara ombak saat menarik ikan', 'Tidak hilang saat mati', 'Bisa diwariskan ke teman satu clan'],
                'type_attributes' => ['rarity' => 'Common', 'enchantments' => ['Lure III', 'Luck of the Sea III', 'Mending', 'Unbreaking III'], 'image_path' => null],
                'delivery_commands' => ['customrod give {player} penjaga-samudra'],
            ],
            'tags' => [
                'slug' => 'tag-nonaktif', 'name' => 'Tag Nonaktif', 'price_coins' => 5, 'sort_order' => 50, 'is_active' => false,
                'short_description' => 'Produk nonaktif — hanya terlihat di panel admin.',
                'benefits' => ['Tag [Old]'],
                'type_attributes' => ['tag_text' => '[Old]', 'color' => '#8a8f98'],
                'delivery_commands' => [],
            ],
        ];

        foreach ($products as $categorySlug => $product) {
            $category($categorySlug)?->products()->firstOrCreate(['slug' => $product['slug']], ['is_active' => true, ...$product]);
        }

        $hiddenCategory = ProductCategory::query()->firstOrCreate(
            ['server_id' => $evertale->id, 'slug' => 'efek-partikel'],
            [
                'name' => 'Efek Partikel', 'icon' => 'zap', 'display_type' => ProductDisplayType::Cosmetic, 'sort_order' => 99, 'is_active' => false,
                'description' => 'Kategori nonaktif — hanya terlihat di panel admin.',
            ],
        );

        $hiddenCategory->products()->firstOrCreate(['slug' => 'jejak-api'], [
            'name' => 'Jejak Api', 'price_coins' => 30, 'is_active' => true,
            'short_description' => 'Partikel api mengikuti langkahmu.',
            'benefits' => ['Partikel api saat berjalan'],
            'type_attributes' => ['tag_text' => '[Api]', 'color' => '#ff6b3d'],
            'delivery_commands' => ['lp user {player} permission set particles.flame true'],
        ]);
    }

    /**
     * Pengaturan yang masih kosong diisi contoh; yang sudah diisi admin tidak diubah.
     */
    private function seedSettings(): void
    {
        $defaults = [
            Setting::WHATSAPP_ADMIN_NUMBER => '6281234567890',
            Setting::SOCIAL_DISCORD_URL => 'https://discord.gg/evertale',
            Setting::SOCIAL_DISCORD_LABEL => 'discord.gg/evertale',
            Setting::SOCIAL_YOUTUBE_URL => 'https://youtube.com/@evertale',
            Setting::SOCIAL_TIKTOK_URL => 'https://tiktok.com/@evertale',
            Setting::STAFF_NICKNAMES => "EverAdmin\nKael_ID",
            Setting::BANNED_WORDS => "anjing\nbabi",
        ];

        foreach ($defaults as $key => $value) {
            if (blank(Setting::get($key))) {
                Setting::put($key, $value);
            }
        }
    }

    private function seedVoteSites(): void
    {
        $evertale = $this->evertale();

        if ($evertale->voteSites()->exists()) {
            return;
        }

        $sites = [
            ['name' => 'Minecraft-MP', 'vote_url' => 'https://minecraft-mp.com/server/000000/vote/', 'description' => 'Situs vote terbesar, hadiah paling banyak.'],
            ['name' => 'MinecraftServers.org', 'vote_url' => 'https://minecraftservers.org/vote/000000', 'description' => null],
            ['name' => 'TopG', 'vote_url' => 'https://topg.org/minecraft-servers/server-000000', 'description' => 'Vote ulang tiap 12 jam.'],
        ];

        foreach ($sites as $sortOrder => $site) {
            VoteSite::query()->create([
                ...$site,
                'server_id' => $evertale->id,
                'cooldown_hours' => $site['name'] === 'TopG' ? 12 : 24,
                'sort_order' => $sortOrder + 1,
                'is_active' => true,
            ]);
        }
    }

    /**
     * Pemain debug + top up (lunas, menunggu, kedaluwarsa, gagal) + pesanan (selesai, menunggu, ditolak).
     * Semua lewat method model asli, jadi saldo dan mutasi Coin konsisten.
     *
     * @return list<Player>
     */
    private function seedPlayersWithActivity(): array
    {
        if (Player::query()->where('name', self::PLAYERS[0]['name'])->exists()) {
            $this->command?->line('  Pemain debug sudah ada, top up & pesanan dilewati.');

            return Player::query()->whereIn('name', array_column(self::PLAYERS, 'name'))->get()->all();
        }

        $packages = CoinPackage::query()->active()->ordered()->get();
        $products = Product::query()->active()->with('category')
            ->whereHas('category', fn ($query) => $query->active()->where('server_id', $this->evertale()->id))
            ->get();
        $autoProducts = $products->reject(fn (Product $product): bool => $product->isCustom())->values();
        $customProduct = $products->first(fn (Product $product): bool => $product->isCustom());

        $players = [];

        foreach (self::PLAYERS as $index => $data) {
            $player = Player::query()->create(['name' => $data['name'], 'edition' => $data['edition'], 'coin_balance' => 0]);
            $players[] = $player;

            $package = $packages[$index % max(1, $packages->count())] ?? null;

            if ($package) {
                $this->paidTopUp($player, $package, daysAgo: 6 - ($index % 5));

                if ($index % 3 === 0) {
                    $this->paidTopUp($player, $packages->last(), daysAgo: 1);
                }
            }

            if ($autoProducts->isNotEmpty()) {
                $this->placeOrderIfAffordable($player, $autoProducts[$index % $autoProducts->count()])?->complete();
            }
        }

        $this->seedUnfinishedTopUps($players[1], $players[2], $players[3], $packages->first());

        if ($customProduct) {
            $this->placeOrderIfAffordable($players[0], $customProduct, $this->customInputsFor($customProduct, '[Sultan]'));
            $this->placeOrderIfAffordable($players[4], $customProduct, $this->customInputsFor($customProduct, '[Raja Kecil]'))
                ?->reject('Teks tag mengandung kata yang tidak diperbolehkan.');
        }

        return $players;
    }

    private function paidTopUp(Player $player, CoinPackage $package, int $daysAgo): void
    {
        $topUp = CoinTopUp::checkout($player, $package);
        $topUp->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        $topUp->applyMidtransStatus([
            'order_id' => $topUp->code,
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => $package->price.'.00',
            'transaction_id' => (string) Str::uuid(),
            'payment_type' => 'qris',
        ]);
    }

    private function seedUnfinishedTopUps(Player $waiting, Player $expired, Player $failed, ?CoinPackage $package): void
    {
        if (! $package) {
            return;
        }

        CoinTopUp::checkout($waiting, $package);

        CoinTopUp::checkout($expired, $package)->forceFill([
            'status' => TopUpStatus::Expired,
            'expires_at' => now()->subDay(),
            'created_at' => now()->subDays(2),
        ])->save();

        $failedTopUp = CoinTopUp::checkout($failed, $package);
        $failedTopUp->applyMidtransStatus([
            'order_id' => $failedTopUp->code,
            'transaction_status' => 'deny',
            'status_code' => '202',
            'gross_amount' => $package->price.'.00',
            'payment_type' => 'qris',
        ]);
    }

    /**
     * @param  list<array{label: string, type: string, value: string}>  $customInputs
     */
    private function placeOrderIfAffordable(Player $player, Product $product, array $customInputs = []): ?Order
    {
        if ($player->refresh()->coin_balance < $product->final_price_coins) {
            return null;
        }

        return Order::place($player, $product, $customInputs);
    }

    /**
     * @return list<array{label: string, type: string, value: string}>
     */
    private function customInputsFor(Product $product, string $text): array
    {
        $values = [];

        foreach ($product->customFieldDefinitions() as $field) {
            $values[$field['key']] = match ($field['type']) {
                CustomFieldType::Color => '#f2c14e',
                CustomFieldType::Textarea => 'Tolong pasang sebelum event Sabtu, terima kasih!',
                CustomFieldType::Text => $text,
            };
        }

        return $product->customInputsFrom($values);
    }

    /**
     * Komentar tampil, balasan staff, komentar ditahan (link), komentar dilaporkan, dan like.
     *
     * @param  list<Player>  $players
     */
    private function seedComments(array $players): void
    {
        $post = NewsPost::query()->forReaders()->first();

        if (! $post || $players === [] || $post->comments()->exists()) {
            return;
        }

        $comment = fn (Player $player, string $body, array $extra = []): NewsComment => NewsComment::query()->create([
            'news_post_id' => $post->id,
            'player_id' => $player->id,
            'author_name' => $player->name,
            'is_staff' => false,
            'body' => $body,
            'status' => CommentStatus::Visible,
            'ip_hash' => NewsComment::hashIp('10.0.0.'.$player->id),
            ...$extra,
        ]);

        $question = $comment($players[0], 'Season 3 keren banget! Dungeon mingguannya reset jam berapa ya?');
        $comment($players[6], 'Reset tiap Senin jam 00.00 WIB. Selamat berburu!', ['parent_id' => $question->id, 'is_staff' => true]);
        $comment($players[1], 'Akhirnya biome custom, gas build base baru 🔥');
        $comment($players[2], 'Mampir ke toko aku di warp dewi, diskon pembukaan: https://contoh.link', [
            'status' => CommentStatus::Pending,
            'held_reason' => 'Berisi link',
        ]);
        $reported = $comment($players[3], 'Server lain lebih bagus, pindah aja semua.');

        foreach (array_slice($players, 4, 2) as $reporter) {
            NewsCommentReport::query()->create(['news_comment_id' => $reported->id, 'player_id' => $reporter->id]);
        }

        foreach ($players as $player) {
            Like::query()->firstOrCreate(['player_id' => $player->id, 'likeable_type' => 'news_post', 'likeable_id' => $post->id]);
        }

        Like::query()->firstOrCreate(['player_id' => $players[1]->id, 'likeable_type' => 'news_comment', 'likeable_id' => $question->id]);
    }

    /**
     * Kiriman plugin EvertaleWebStatistic tiruan: status (online, Vote Party, TPS) dan ekonomi (top saldo).
     */
    private function seedPluginSnapshots(): void
    {
        $now = time();

        $onlinePlayers = array_map(fn (array $player, int $index): array => [
            'uuid' => sprintf('00000000-0000-0000-0000-%012d', $index + 1),
            'name' => $player['name'],
            'rank' => $player['rank'] ? ['group' => $player['rank'], 'weight' => 100 - $index, 'prefixRaw' => $player['prefix'].' '] : null,
            'bedrock' => $player['edition'] === 'bedrock',
            'xuid' => $player['edition'] === 'bedrock' ? (string) (2535400000000000 + $index) : null,
            'skin' => null,
            'balance' => 1_000_000 - $index * 90_000,
        ], self::PLAYERS, array_keys(self::PLAYERS));

        WebBridgeSnapshot::record(WebBridgeSnapshot::TYPE_STATUS, [
            'version' => 1,
            'type' => 'status',
            'timestamp' => $now,
            'online' => count($onlinePlayers),
            'maxPlayers' => 100,
            'performance' => ['tps' => 19.92, 'mspt' => 14.6, 'uptimeSeconds' => 6 * 3600 + 1260],
            'voteparty' => ['current' => 37, 'required' => 50],
            'players' => $onlinePlayers,
        ], $now);

        /** Sama seperti kiriman status asli: pemain online tercatat "pernah join". Sinkron penuh sengaja tidak ditandai,
         *  jadi pengecekan nickname store tetap belum aktif di data debug. */
        MinecraftPlayer::upsertFromPlugin($onlinePlayers, isFullSync: false);

        $topBalances = [
            ['NalaBlu', 12_480_000, 'noctis'], ['RizkyPvP', 9_215_500, 'crescent'], ['DewiBuilds', 7_902_000, 'selene'],
            ['Sultan_Andi', 5_330_750, null], ['Kael_ID', 4_118_000, 'helper'], ['FajarMC', 3_760_200, 'lunaris'],
            ['.AyuChan', 2_994_000, 'everie'], ['RafiGG', 2_501_300, null],
        ];

        WebBridgeSnapshot::record(WebBridgeSnapshot::TYPE_ECONOMY, [
            'version' => 1,
            'type' => 'economy',
            'timestamp' => $now,
            'economy' => [
                'total' => 61_870_431.5,
                'top' => array_map(fn (array $entry, int $index): array => [
                    'uuid' => sprintf('00000000-0000-0000-0001-%012d', $index + 1),
                    'name' => $entry[0],
                    'balance' => (float) $entry[1],
                    'rankGroup' => $entry[2],
                ], $topBalances, array_keys($topBalances)),
            ],
            'meta' => ['lastResyncAt' => $now - 3 * 3600, 'cacheEntries' => 512],
        ], $now);
    }

    private function evertale(): Server
    {
        return Server::query()->where('slug', 'evertalemc')->firstOrFail();
    }
}
