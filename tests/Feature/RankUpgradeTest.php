<?php

namespace Tests\Feature;

use App\FulfillmentMode;
use App\Http\Controllers\StoreAccessController;
use App\Models\MinecraftPlayer;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\OrderStatus;
use App\ProductDisplayType;
use App\PurchaseQuote;
use App\Services\RankUpgrade;
use App\UpgradeOwnedPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PaysOrders;
use Tests\Concerns\SendsWebBridgeRequests;
use Tests\TestCase;

/**
 * Upgrade rank bayar selisih: rank permanen pemain dari laporan grup LuckPerms plugin + pesanan web yang belum dilaporkan.
 */
class RankUpgradeTest extends TestCase
{
    use PaysOrders;
    use RefreshDatabase;
    use SendsWebBridgeRequests;

    private const PLAYER_UUID = 'aaaa-1111';

    private ProductCategory $rankCategory;

    private Product $noctis;

    private Product $crescent;

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureWebBridgeSecret();
        $this->enableMidtransSandbox();

        $server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
        $this->rankCategory = ProductCategory::factory()->for($server)->ofType(ProductDisplayType::Rank)
            ->withDurationOptions([30, null])
            ->create(['name' => 'Rank', 'slug' => 'rank', 'upgrade_enabled' => true]);

        $this->noctis = $this->rankProduct('Noctis', tier: 1, prices: ['30' => 10_000, 'permanen' => 23_000]);
        $this->crescent = $this->rankProduct('Crescent', tier: 2, prices: ['30' => 20_000, 'permanen' => 56_000], equivalentGroups: ['crescent_lama']);

        $this->player = Player::factory()->create(['name' => 'NalaBlu', 'edition' => 'java', 'minecraft_uuid' => self::PLAYER_UUID]);
    }

    public function test_full_sync_with_groups_stores_permanent_groups_and_activates_upgrade(): void
    {
        $this->assertFalse(app(RankUpgrade::class)->isActive(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole()));

        $this->sendToWebBridge('players', $this->playersPayload([
            ['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu', 'bedrock' => false, 'groups' => ['Noctis', 'default', 'noctis']],
        ]))->assertOk()->assertJson(['syncComplete' => true]);

        $this->assertTrue(app(RankUpgrade::class)->isActive(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole()));
        $this->assertSame(['noctis', 'default'], $this->minecraftPlayer()->permanentGroups());
        $this->assertNotNull($this->minecraftPlayer()->groups_reported_at);
    }

    public function test_full_sync_without_groups_included_does_not_activate_upgrade(): void
    {
        $this->sendToWebBridge('players', $this->playersPayload([
            ['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu', 'bedrock' => false],
        ], groupsIncluded: false))->assertOk();

        $this->assertFalse(app(RankUpgrade::class)->isActive(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole()));
    }

    public function test_reports_without_groups_keep_the_last_reported_groups(): void
    {
        $this->reportGroups(['noctis']);

        $this->sendToWebBridge('players', $this->playersPayload([
            ['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu', 'bedrock' => false],
        ], groupsIncluded: false))->assertOk();
        $this->sendToWebBridge('status', [
            'version' => 1, 'type' => 'status', 'timestamp' => time(), 'online' => 1,
            'players' => [['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu']],
        ])->assertOk();

        $this->assertSame(['noctis'], $this->minecraftPlayer()->permanentGroups());
    }

    public function test_update_mode_replaces_the_groups_of_one_player_without_completing_a_sync(): void
    {
        $this->reportGroups(['noctis']);

        $this->sendToWebBridge('players', [
            'version' => 1, 'type' => 'players', 'timestamp' => time(), 'mode' => 'update',
            'players' => [['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu', 'bedrock' => false, 'groups' => ['crescent']]],
        ])->assertOk()->assertJson(['received' => 1, 'syncComplete' => false]);

        $this->assertSame(['crescent'], $this->minecraftPlayer()->permanentGroups());
    }

    public function test_everything_sells_at_full_price_before_the_first_rank_report(): void
    {
        MinecraftPlayer::factory()->create(['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu', 'permanent_groups' => ['crescent']]);

        $this->actingAsPlayer()->get($this->crescent->storeUrl())
            ->assertOk()
            ->assertSee('data-expected-price="56000"', false)
            ->assertDontSee('Sudah dimiliki');
    }

    public function test_owner_of_a_lower_permanent_rank_pays_the_difference(): void
    {
        $this->reportGroups(['noctis']);

        $this->actingAsPlayer()->get($this->crescent->storeUrl())
            ->assertOk()
            ->assertSee('Potongan Noctis')
            ->assertSee('data-expected-price="33000"', false)
            ->assertSee('data-expected-price="20000"', false);

        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'crescent']), ['option' => 'permanen', 'expected_price' => 33_000])
            ->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([33_000, 23_000, 'Noctis', true], [$order->price, $order->upgrade_credit, $order->upgrade_from_name, $order->grants_permanent_rank]);
        $this->assertTrue($order->upgradeFrom->is($this->noctis));
        $this->assertSame(['lp user NalaBlu parent set vip', 'lp user NalaBlu parent remove noctis'], $this->payOrder($order)->delivery->commands);
    }

    public function test_a_higher_temporary_rank_sells_at_full_price_without_removing_anything(): void
    {
        $this->reportGroups(['noctis']);

        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'crescent']), ['option' => '30', 'expected_price' => 20_000])
            ->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([20_000, null, false], [$order->price, $order->upgrade_from_name, $order->grants_permanent_rank]);
        $this->assertSame(['lp user NalaBlu parent addtemp vip 30d accumulate'], $this->payOrder($order)->delivery->commands);
    }

    public function test_owned_price_follows_the_category_setting(): void
    {
        $this->noctis->update(['duration_prices' => [
            ...$this->noctis->duration_prices,
            'permanen' => [...$this->noctis->duration_prices['permanen'], 'discount_type' => 'fixed', 'discount_value' => 10_000],
        ]]);
        $this->reportGroups(['noctis']);

        $this->assertSame(33_000, $this->permanentQuoteFor($this->crescent)->price);

        $this->rankCategory->update(['upgrade_owned_price' => UpgradeOwnedPrice::Current]);

        $this->assertSame(43_000, $this->permanentQuoteFor($this->crescent)->price);
    }

    public function test_upgrade_never_costs_less_than_the_minimum_qris_payment(): void
    {
        $this->crescent->update(['duration_prices' => [
            ...$this->crescent->duration_prices,
            'permanen' => [...$this->crescent->duration_prices['permanen'], 'discount_type' => 'fixed', 'discount_value' => 40_000],
        ]]);
        $this->reportGroups(['noctis']);

        $quote = $this->permanentQuoteFor($this->crescent);
        $this->assertSame([RankUpgrade::MINIMUM_UPGRADE_PRICE, 23_000, 32_000], [$quote->price, $quote->credit, $quote->discountAmount()]);
    }

    public function test_discount_is_calculated_from_the_price_left_after_the_owned_rank(): void
    {
        $this->crescent->update(['duration_prices' => [
            ...$this->crescent->duration_prices,
            'permanen' => [...$this->crescent->duration_prices['permanen'], 'discount_type' => 'percent', 'discount_value' => 50],
        ]]);
        $this->reportGroups(['noctis']);

        $quote = $this->permanentQuoteFor($this->crescent);
        $this->assertSame([16_500, 23_000, 16_500], [$quote->price, $quote->credit, $quote->discountAmount()]);

        $this->actingAsPlayer()->get($this->crescent->storeUrl())
            ->assertOk()
            ->assertSee('data-expected-price="16500"', false)
            ->assertSeeInOrder(['Harga normal', 'Rp56.000', 'Potongan Noctis', '−Rp23.000', 'Diskon', '−Rp16.500', 'Diskon dihitung dari Rp33.000, sisa setelah potongan rank.'])
            ->assertSeeInOrder(['Harga untukmu: Noctis ke Crescent', 'Crescent lagi diskon', 'Diskon 50% dihitung dari Rp33.000', 'Bukan dari harga normal Rp56.000']);
    }

    public function test_upgrade_example_prefers_a_discounted_rank(): void
    {
        $eclipse = $this->rankProduct('Eclipse', tier: 3, prices: ['30' => 40_000, 'permanen' => 100_000]);
        $eclipse->update(['duration_prices' => [
            ...$eclipse->duration_prices,
            'permanen' => [...$eclipse->duration_prices['permanen'], 'discount_type' => 'percent', 'discount_value' => 50],
        ]]);

        foreach (['default' => 'Contoh: Crescent ke Eclipse', 'noctis' => 'Harga untukmu: Noctis ke Eclipse'] as $group => $heading) {
            $this->reportGroups([$group]);

            $this->actingAsPlayer()->get(route('server.store.category', 'rank'))
                ->assertOk()
                ->assertSeeInOrder([$heading, 'Eclipse lagi diskon']);
        }
    }

    public function test_price_parts_add_up_when_the_owned_rank_is_worth_more(): void
    {
        $this->noctis->update(['duration_prices' => [
            ...$this->noctis->duration_prices,
            'permanen' => [...$this->noctis->duration_prices['permanen'], 'price' => 80_000],
        ]]);
        $this->reportGroups(['noctis']);

        $quote = $this->permanentQuoteFor($this->crescent);
        $this->assertSame([RankUpgrade::MINIMUM_UPGRADE_PRICE, 55_000, 0], [$quote->price, $quote->credit, $quote->discountAmount()]);
    }

    public function test_store_explains_the_upgrade_with_the_players_own_price(): void
    {
        $this->reportGroups(['noctis']);

        foreach ([route('server.store.category', 'rank'), $this->crescent->storeUrl()] as $url) {
            $this->actingAsPlayer()->get($url)
                ->assertOk()
                ->assertSee('href="#cara-upgrade"', false)
                ->assertSeeInOrder(['Cara hitung upgrade rank', 'Harga untukmu: Noctis ke Crescent', 'Rp56.000', 'Potongan Noctis', '−Rp23.000', 'Yang dibayar', 'Rp33.000']);
        }
    }

    public function test_store_explains_the_upgrade_with_an_example_when_there_is_no_upgrade_left_to_offer(): void
    {
        foreach ([['default'], ['crescent']] as $groups) {
            $this->reportGroups($groups);

            $this->actingAsPlayer()->get($this->noctis->storeUrl())
                ->assertOk()
                ->assertSeeInOrder(['Contoh: Noctis ke Crescent', 'Yang dibayar', 'Rp33.000']);
        }
    }

    public function test_upgrade_explanation_is_hidden_while_upgrades_are_not_in_effect(): void
    {
        $this->actingAsPlayer()->get(route('server.store.category', 'rank'))->assertOk()->assertDontSee('cara-upgrade');

        $this->reportGroups(['noctis']);
        $this->rankCategory->update(['upgrade_enabled' => false]);

        $this->actingAsPlayer()->get($this->crescent->storeUrl())->assertOk()->assertDontSee('cara-upgrade');
    }

    public function test_custom_rank_also_deducts_the_owned_rank(): void
    {
        $this->crescent->update(['fulfillment_mode' => FulfillmentMode::Manual, 'custom_fields' => []]);
        $this->reportGroups(['noctis']);

        $this->actingAsPlayer()->get($this->crescent->storeUrl())
            ->assertOk()
            ->assertSee('data-expected-price="33000"', false)
            ->assertSee('Harga untukmu: Noctis ke Crescent');

        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'crescent']), ['option' => 'permanen', 'expected_price' => 33_000])
            ->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([33_000, 23_000, 'Potongan Noctis', null], [$order->price, $order->upgrade_credit, $order->credit_label, $order->delivery_commands]);
    }

    public function test_highest_permanent_rank_closes_every_rank_and_purchases_are_refused(): void
    {
        $this->reportGroups(['crescent']);

        $this->actingAsPlayer()->get($this->noctis->storeUrl())
            ->assertOk()
            ->assertSee('Kamu sudah punya Crescent permanen, yang lebih tinggi dari Noctis.')
            ->assertDontSee('data-purchase-form', false);
        $this->actingAsPlayer()->get(route('server.store.category', 'rank'))
            ->assertOk()
            ->assertSee('Sudah dimiliki');

        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'crescent']), ['option' => '30'])
            ->assertSessionHasErrors(['option' => 'Kamu sudah punya rank ini atau yang lebih tinggi.']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_equivalent_group_counts_as_the_rank(): void
    {
        $this->reportGroups(['crescent_lama']);

        $this->assertTrue(app(RankUpgrade::class)->standingFor($this->rankCategory, $this->player)->ownedProduct->is($this->crescent));
    }

    public function test_store_greeting_shows_the_players_highest_permanent_rank(): void
    {
        $this->actingAsPlayer()->get(route('server.store'))
            ->assertOk()
            ->assertDontSee('Rank kamu');

        $this->rankCategory->update(['upgrade_enabled' => false]);
        $this->reportGroups(['noctis', 'crescent']);

        $this->actingAsPlayer()->get(route('server.store'))
            ->assertOk()
            ->assertSeeInOrder(['Halo, NalaBlu!', 'Rank kamu', 'Crescent']);
    }

    public function test_wallet_without_uuid_is_matched_by_nickname(): void
    {
        $this->reportGroups(['noctis']);
        $this->player->update(['minecraft_uuid' => null]);

        $this->actingAsPlayer()->get(route('server.store.category', 'rank'))
            ->assertOk()
            ->assertSee('Upgrade permanen Rp33.000');
    }

    public function test_web_orders_count_until_the_plugin_reports_after_them(): void
    {
        $this->reportGroups([]);

        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'noctis']), ['option' => 'permanen', 'expected_price' => 23_000])
            ->assertSessionHasNoErrors();
        $this->payOrder();
        $this->assertSame(33_000, $this->permanentQuoteFor($this->crescent)->price, 'pesanan yang sudah dibayar dihitung milik pemain');

        $order = Order::query()->sole();
        $order->complete('Dikirim otomatis oleh server.');
        $this->minecraftPlayer()->update(['groups_reported_at' => now()->subMinute()]);
        $this->assertSame(33_000, $this->permanentQuoteFor($this->crescent)->price, 'selesai, plugin belum melapor');

        $this->reportGroups([]);
        $order->update(['processed_at' => now()->subMinute()]);
        $this->assertSame(56_000, $this->permanentQuoteFor($this->crescent)->price, 'plugin melapor rank sudah tidak ada');
    }

    public function test_purchase_is_refused_when_the_price_changed_since_the_page_was_opened(): void
    {
        $this->reportGroups(['noctis']);

        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'crescent']), ['option' => 'permanen', 'expected_price' => 56_000])
            ->assertSessionHasErrors('price');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_rejected_upgrade_order_no_longer_counts_as_an_owned_rank(): void
    {
        $this->reportGroups([]);
        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'noctis']), ['option' => 'permanen', 'expected_price' => 23_000]);
        $order = $this->payOrder();
        $this->assertSame(33_000, $this->permanentQuoteFor($this->crescent)->price);

        $order->reject('Salah beli.');

        $this->assertSame(56_000, $this->permanentQuoteFor($this->crescent)->price);
    }

    public function test_unpaid_and_cancelled_orders_do_not_count_as_an_owned_rank(): void
    {
        $this->reportGroups([]);
        $this->actingAsPlayer()
            ->post(route('server.store.purchase', ['rank', 'noctis']), ['option' => 'permanen', 'expected_price' => 23_000]);

        $this->assertSame(OrderStatus::AwaitingPayment, Order::query()->sole()->status);
        $this->assertSame(56_000, $this->permanentQuoteFor($this->crescent)->price);
    }

    public function test_categories_without_upgrade_sell_at_full_price(): void
    {
        $this->rankCategory->update(['upgrade_enabled' => false]);
        $this->reportGroups(['crescent']);

        $quote = $this->permanentQuoteFor($this->crescent);
        $this->assertSame([56_000, false, []], [$quote->price, $quote->isOwned, $quote->extraCommands]);
    }

    public function test_admin_can_only_enable_upgrade_when_every_rank_has_a_unique_group_and_tier(): void
    {
        $this->actingAs(User::factory()->create());
        $this->rankCategory->update(['upgrade_enabled' => false]);

        $this->noctis->update(['type_attributes' => ['tier' => 2, 'color' => '#ffffff', 'luckperms_group' => 'noctis']]);
        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload())
            ->assertSessionHasErrors('upgrade_enabled');

        $this->noctis->update(['type_attributes' => ['tier' => 1, 'color' => '#ffffff', 'luckperms_group' => '']]);
        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload())
            ->assertSessionHasErrors(['upgrade_enabled' => 'Isi grup LuckPerms rank Noctis dulu sebelum menyalakan upgrade.']);

        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload(['display_type' => 'item']))
            ->assertSessionHasErrors('upgrade_enabled');

        $this->noctis->update(['type_attributes' => ['tier' => 1, 'color' => '#ffffff', 'luckperms_group' => 'noctis']]);
        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload(['upgrade_owned_price' => 'current']))
            ->assertSessionHasNoErrors();

        $category = $this->rankCategory->refresh();
        $this->assertTrue($category->usesRankUpgrade());
        $this->assertSame(UpgradeOwnedPrice::Current, $category->upgrade_owned_price);
    }

    public function test_rank_product_needs_a_unique_luckperms_group_and_tier_when_upgrade_is_enabled(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.products.store'), $this->productPayload(['type_attributes' => ['tier' => 3, 'color' => '#f8d045', 'luckperms_group' => '']]))
            ->assertSessionHasErrors('type_attributes.luckperms_group');
        $this->post(route('admin.products.store'), $this->productPayload(['type_attributes' => ['tier' => 2, 'color' => '#f8d045', 'luckperms_group' => 'eclipse']]))
            ->assertSessionHasErrors('type_attributes.tier');
        $this->post(route('admin.products.store'), $this->productPayload(['type_attributes' => ['tier' => 3, 'color' => '#f8d045', 'luckperms_group' => 'eclipse', 'equivalent_groups' => "crescent_lama\n"]]))
            ->assertSessionHasErrors('type_attributes.luckperms_group');
        $this->post(route('admin.products.store'), $this->productPayload(['type_attributes' => ['tier' => 3, 'color' => '#f8d045', 'luckperms_group' => 'Eclipse Rank']]))
            ->assertSessionHasErrors('type_attributes.luckperms_group');

        $this->post(route('admin.products.store'), $this->productPayload(['type_attributes' => ['tier' => 3, 'color' => '#f8d045', 'luckperms_group' => ' Eclipse ', 'equivalent_groups' => "Eclipse_Old\n\n"]]))
            ->assertSessionHasNoErrors();

        $eclipse = Product::query()->where('slug', 'eclipse')->sole();
        $this->assertSame(['eclipse', 'eclipse_old'], $eclipse->luckPermsGroups());
        $this->assertSame(['lp user {player} parent remove noctis', 'lp user {player} parent remove crescent', 'lp user {player} parent remove crescent_lama'], app(RankUpgrade::class)->removalCommandsFor($eclipse));
    }

    public function test_admin_status_page_shows_rank_report_state(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.server-status'))
            ->assertOk()
            ->assertSee('Menunggu laporan pertama');

        $this->reportGroups(['noctis']);
        MinecraftPlayer::factory()->create(['permanent_groups' => []]);

        $this->get(route('admin.server-status'))
            ->assertOk()
            ->assertSee('Data rank pemain')
            ->assertSeeInOrder(['Pemain dengan rank permanen', '1'])
            ->assertDontSee('Menunggu laporan pertama');
    }

    /**
     * @param  array<string, int>  $prices
     * @param  list<string>  $equivalentGroups
     */
    private function rankProduct(string $name, int $tier, array $prices, array $equivalentGroups = []): Product
    {
        return Product::factory()->for($this->rankCategory, 'category')->withDurationPrices($prices)->create([
            'name' => $name,
            'slug' => strtolower($name),
            'price' => min($prices),
            'type_attributes' => ['tier' => $tier, 'color' => '#ffffff', 'luckperms_group' => strtolower($name), 'equivalent_groups' => $equivalentGroups],
        ]);
    }

    /**
     * Sinkron penuh dari plugin dengan grup permanen pemain.
     *
     * @param  list<string>  $groups
     */
    private function reportGroups(array $groups): void
    {
        $this->sendToWebBridge('players', $this->playersPayload([
            ['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu', 'bedrock' => false, 'groups' => $groups],
        ]))->assertOk();
    }

    private function permanentQuoteFor(Product $product): PurchaseQuote
    {
        $rankUpgrade = app(RankUpgrade::class);
        $product = $product->fresh();

        return $rankUpgrade->quote($product, $product->findPurchaseOption('permanen'), $rankUpgrade->standingFor($product->category, $this->player));
    }

    private function minecraftPlayer(): MinecraftPlayer
    {
        return MinecraftPlayer::query()->where('uuid', self::PLAYER_UUID)->sole();
    }

    private function actingAsPlayer(): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $this->player->name, 'edition' => 'java']]);
    }

    /**
     * @param  list<array<string, mixed>>  $players
     * @return array<string, mixed>
     */
    private function playersPayload(array $players, bool $groupsIncluded = true): array
    {
        return [
            'version' => 1,
            'type' => 'players',
            'timestamp' => time(),
            'mode' => 'full',
            'syncId' => 'sync-'.uniqid(),
            'batch' => ['index' => 1, 'total' => 1],
            'groupsIncluded' => $groupsIncluded,
            'players' => $players,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function categoryPayload(array $overrides = []): array
    {
        return [
            'name' => 'Rank',
            'slug' => 'rank',
            'icon' => 'crown',
            'display_type' => 'rank',
            'description' => '',
            'sort_order' => 1,
            'is_active' => '1',
            'duration_days_list' => '30',
            'has_permanent_option' => '1',
            'upgrade_enabled' => '1',
            'upgrade_owned_price' => 'normal',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function productPayload(array $overrides = []): array
    {
        return [
            'product_category_id' => $this->rankCategory->id,
            'name' => 'Eclipse',
            'slug' => '',
            'benefits' => 'Prefix [ECLIPSE]',
            'fulfillment_mode' => 'automatic',
            'sort_order' => 3,
            'is_active' => '1',
            'duration_prices' => [
                '30' => ['price' => '40000', 'discount_type' => '', 'discount_value' => '', 'delivery_commands' => 'lp user {player} parent addtemp eclipse 30d accumulate'],
                'permanen' => ['price' => '120000', 'discount_type' => '', 'discount_value' => '', 'delivery_commands' => 'lp user {player} parent add eclipse'],
            ],
            ...$overrides,
        ];
    }
}
