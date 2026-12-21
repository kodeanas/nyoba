<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\OrderStatus;
use App\ProductDisplayType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PaysOrders;
use Tests\Concerns\SendsWebBridgeRequests;
use Tests\TestCase;

/**
 * Paket: beberapa produk otomatis dengan satu harga. Rank di dalamnya mengikuti saklar "potong harga bila rank sudah dimiliki".
 */
class BundleTest extends TestCase
{
    use PaysOrders;
    use RefreshDatabase;
    use SendsWebBridgeRequests;

    private const PLAYER_UUID = 'bbbb-2222';

    private Server $server;

    private ProductCategory $rankCategory;

    private ProductCategory $bundleCategory;

    private Product $noctis;

    private Product $crescent;

    private Product $balance;

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureWebBridgeSecret();
        $this->enableMidtransSandbox();

        $this->server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
        $this->rankCategory = ProductCategory::factory()->for($this->server)->ofType(ProductDisplayType::Rank)
            ->withDurationOptions([30, null])
            ->create(['name' => 'Rank', 'slug' => 'rank', 'upgrade_enabled' => true, 'sort_order' => 1]);
        $balanceCategory = ProductCategory::factory()->for($this->server)->ofType(ProductDisplayType::Currency)
            ->create(['name' => 'Balance', 'slug' => 'balance', 'sort_order' => 2]);
        $this->bundleCategory = ProductCategory::factory()->for($this->server)->ofType(ProductDisplayType::Bundle)
            ->create(['name' => 'Paket', 'slug' => 'paket', 'sort_order' => 3]);

        $this->noctis = $this->rankProduct('Noctis', tier: 1, prices: ['30' => 10_000, 'permanen' => 23_000]);
        $this->crescent = $this->rankProduct('Crescent', tier: 2, prices: ['30' => 20_000, 'permanen' => 56_000]);
        $this->balance = Product::factory()->for($balanceCategory, 'category')->create([
            'name' => 'Balance 50K', 'slug' => 'balance-50k', 'price' => 30_000,
            'delivery_commands' => ['eco give {player} 50000'], 'type_attributes' => ['amount' => 50000],
        ]);

        $this->player = Player::factory()->create(['name' => 'NalaBlu', 'edition' => 'java', 'minecraft_uuid' => self::PLAYER_UUID]);
    }

    public function test_admin_creates_a_bundle_from_product_choices(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.products.create', ['kategori' => $this->bundleCategory->id]))
            ->assertOk()
            ->assertSee("{$this->crescent->id}:permanen", false)
            ->assertDontSee("{$this->crescent->id}:30", false)
            ->assertSee("{$this->balance->id}:default", false);

        $this->post(route('admin.products.store'), $this->bundlePayload())->assertSessionHasNoErrors();

        $bundle = Product::query()->where('name', 'Paket Starter')->sole();
        $this->assertSame([
            ['product_id' => $this->crescent->id, 'option' => 'permanen'],
            ['product_id' => $this->balance->id, 'option' => 'default'],
        ], $bundle->type_attributes['items']);
        $this->assertFalse($bundle->creditsOwnedRank());
        $this->assertSame('automatic', $bundle->fulfillment_mode->value);
        $this->assertSame(86_000, $bundle->bundleValue());
        $this->assertSame(1, $bundle->purchase_limit);
    }

    public function test_bundle_items_are_validated(): void
    {
        $this->actingAs(User::factory()->create());
        $custom = Product::factory()->custom()->for($this->rankCategory, 'category')->create(['name' => 'Rank Custom']);
        $otherBundle = $this->bundle(['name' => 'Paket Lain', 'slug' => 'paket-lain']);

        $invalidItemSets = [
            'satu produk' => [["{$this->balance->id}:default"], 'type_attributes.items'],
            'rank sementara' => [["{$this->crescent->id}:30", "{$this->balance->id}:default"], 'type_attributes.items.0.product_id'],
            'dua rank' => [["{$this->crescent->id}:permanen", "{$this->noctis->id}:permanen"], 'type_attributes.items.1.product_id'],
            'produk custom' => [["{$custom->id}:default", "{$this->balance->id}:default"], 'type_attributes.items.0.product_id'],
            'paket di paket' => [["{$otherBundle->id}:default", "{$this->balance->id}:default"], 'type_attributes.items.0.product_id'],
            'produk ganda' => [["{$this->balance->id}:default", "{$this->balance->id}:default"], 'type_attributes.items.1.product_id'],
        ];

        foreach ($invalidItemSets as $case => [$items, $errorKey]) {
            $this->post(route('admin.products.store'), $this->bundlePayload(['type_attributes' => ['items' => $items]]))
                ->assertSessionHasErrors($errorKey);
            $this->assertSame(0, Product::query()->where('name', 'Paket Starter')->count(), $case);
        }
    }

    public function test_product_inside_a_bundle_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        $this->bundle();

        $this->delete(route('admin.products.destroy', $this->balance))->assertSessionHas('error');

        $this->assertModelExists($this->balance);
    }

    public function test_hidden_item_shows_a_warning_but_still_ships(): void
    {
        $this->actingAs(User::factory()->create());
        $bundle = $this->bundle();
        $this->balance->update(['is_active' => false]);

        $this->get(route('admin.products.edit', $bundle))
            ->assertOk()
            ->assertSee('sedang disembunyikan dari store');

        $this->reportGroups([]);
        $this->purchase($bundle, 70_000)->assertSessionHasNoErrors();
        $this->assertContains('eco give NalaBlu 50000', $this->payOrder()->delivery->commands);
    }

    public function test_player_without_the_rank_pays_full_price_and_receives_everything_in_order(): void
    {
        $bundle = $this->bundle();
        $this->reportGroups([]);

        $this->actingAsPlayer()->get(route('evertalemc.store.category', 'paket'))
            ->assertOk()
            ->assertSee('Hemat 18%')
            ->assertSee('Crescent (Permanen)');

        $this->purchase($bundle, 70_000)->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([70_000, true, $this->crescent->id, null], [$order->price, $order->grants_permanent_rank, $order->rank_product_id, $order->credit_label]);
        $this->assertSame([
            'lp user NalaBlu parent set vip',
            'lp user NalaBlu parent remove noctis',
            'eco give NalaBlu 50000',
            'broadcast NalaBlu beli paket',
        ], $this->payOrder($order)->delivery->commands);
    }

    public function test_bundle_rank_counts_as_owned_for_later_rank_purchases(): void
    {
        $bundle = $this->bundle();
        $this->reportGroups([]);

        $this->purchase($bundle, 70_000)->assertSessionHasNoErrors();
        $this->payOrder();

        $this->actingAsPlayer()->get($this->crescent->storeUrl())->assertOk()->assertSee('Sudah dimiliki');
    }

    public function test_closed_bundle_cannot_be_bought_by_an_owner_of_the_rank_or_higher(): void
    {
        $bundle = $this->bundle();
        $this->reportGroups(['crescent']);

        $this->actingAsPlayer()->get(route('evertalemc.store.category', 'paket'))->assertOk()->assertSee('Rank-nya sudah dimiliki');

        $this->purchase($bundle, 70_000)->assertSessionHasErrors('option');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_closed_bundle_sells_at_full_price_to_an_owner_of_a_lower_rank(): void
    {
        $bundle = $this->bundle();
        $this->reportGroups(['noctis']);

        $this->purchase($bundle, 70_000)->assertSessionHasNoErrors();

        $this->assertNull(Order::query()->sole()->credit_label);
    }

    public function test_crediting_bundle_skips_an_owned_rank_and_deducts_its_value(): void
    {
        $bundle = $this->bundle(creditsOwnedRank: true);
        $this->reportGroups(['crescent']);

        $this->actingAsPlayer()->get($bundle->storeUrl())->assertOk()->assertSee('Crescent sudah dimiliki');

        $this->purchase($bundle, 14_000)->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([14_000, 56_000, 'Crescent sudah dimiliki', null, false], [$order->price, $order->upgrade_credit, $order->credit_label, $order->rank_product_id, $order->grants_permanent_rank]);
        $this->assertSame(['eco give NalaBlu 50000', 'broadcast NalaBlu beli paket'], $this->payOrder($order)->delivery->commands);
    }

    public function test_bundle_discount_is_calculated_after_the_rank_credit(): void
    {
        $bundle = $this->bundle(['discount_type' => 'percent', 'discount_value' => 10], creditsOwnedRank: true);
        $this->reportGroups(['noctis']);

        $this->purchase($bundle, 42_300)->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([42_300, 23_000], [$order->price, $order->upgrade_credit]);
    }

    public function test_crediting_bundle_works_like_an_upgrade_for_a_lower_rank(): void
    {
        $bundle = $this->bundle(creditsOwnedRank: true);
        $this->reportGroups(['noctis']);

        $this->purchase($bundle, 47_000)->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([47_000, 23_000, 'Potongan Noctis', $this->crescent->id], [$order->price, $order->upgrade_credit, $order->credit_label, $order->rank_product_id]);
        $this->assertContains('lp user NalaBlu parent remove noctis', $this->payOrder($order)->delivery->commands);
    }

    public function test_bundle_outside_its_schedule_is_hidden(): void
    {
        $bundle = $this->bundle(['available_until' => now()->subMinute()]);
        $upcoming = $this->bundle(['name' => 'Paket Nanti', 'slug' => 'paket-nanti', 'available_from' => now()->addDay()]);

        $this->actingAsPlayer()->get(route('evertalemc.store.category', 'paket'))
            ->assertOk()
            ->assertDontSee('Paket Starter')
            ->assertDontSee('Paket Nanti');
        $this->actingAsPlayer()->get($bundle->storeUrl())->assertNotFound();
        $this->actingAsPlayer()->get($upcoming->storeUrl())->assertNotFound();
        $this->purchase($bundle, 70_000)->assertNotFound();
    }

    public function test_purchase_limit_counts_orders_that_were_not_rejected_or_cancelled(): void
    {
        $bundle = $this->bundle(['purchase_limit' => 1, 'type_attributes' => ['items' => [
            ['product_id' => $this->balance->id, 'option' => 'default'],
            ['product_id' => $this->noctis->id, 'option' => 'permanen'],
        ], 'credits_owned_rank' => true]]);

        $this->purchase($bundle, 70_000)->assertSessionHasNoErrors();
        $this->payOrder();
        $this->actingAsPlayer()->get($bundle->storeUrl())->assertOk()->assertSee('batas pembelian');
        $this->purchase($bundle, 70_000)->assertSessionHasErrors('option');

        Order::query()->sole()->reject('Salah beli.');
        $this->purchase($bundle, 70_000)->assertSessionHasNoErrors();
        $this->assertSame(1, Order::query()->where('status', '!=', OrderStatus::Rejected)->count());

        Order::query()->where('status', OrderStatus::AwaitingPayment)->sole()->update(['status' => OrderStatus::Cancelled]);
        $this->purchase($bundle, 70_000)->assertSessionHasNoErrors();
        $this->assertSame(1, Order::query()->where('status', OrderStatus::AwaitingPayment)->count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bundle(array $attributes = [], bool $creditsOwnedRank = false): Product
    {
        return Product::factory()->for($this->bundleCategory, 'category')->create([
            'name' => 'Paket Starter',
            'slug' => 'paket-starter',
            'price' => 70_000,
            'delivery_commands' => ['broadcast {player} beli paket'],
            'type_attributes' => ['items' => [
                ['product_id' => $this->crescent->id, 'option' => 'permanen'],
                ['product_id' => $this->balance->id, 'option' => 'default'],
            ], 'credits_owned_rank' => $creditsOwnedRank],
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, int>  $prices
     */
    private function rankProduct(string $name, int $tier, array $prices): Product
    {
        return Product::factory()->for($this->rankCategory, 'category')->withDurationPrices($prices)->create([
            'name' => $name,
            'slug' => strtolower($name),
            'price' => min($prices),
            'type_attributes' => ['tier' => $tier, 'color' => '#ffffff', 'luckperms_group' => strtolower($name), 'equivalent_groups' => []],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function bundlePayload(array $overrides = []): array
    {
        return [
            'product_category_id' => $this->bundleCategory->id,
            'name' => 'Paket Starter',
            'benefits' => '',
            'price' => 70_000,
            'discount_type' => '',
            'delivery_commands' => '',
            'sort_order' => 1,
            'is_active' => '1',
            'purchase_limit' => '1',
            'available_from' => '',
            'available_until' => '',
            'type_attributes' => ['items' => ["{$this->crescent->id}:permanen", "{$this->balance->id}:default", '']],
            ...$overrides,
        ];
    }

    /**
     * Sinkron penuh dari plugin dengan grup permanen pemain (sekaligus mengaktifkan hitungan rank).
     *
     * @param  list<string>  $groups
     */
    private function reportGroups(array $groups): void
    {
        $this->sendToWebBridge('players', [
            'version' => 1,
            'type' => 'players',
            'timestamp' => time(),
            'mode' => 'full',
            'syncId' => 'sync-'.uniqid(),
            'batch' => ['index' => 1, 'total' => 1],
            'groupsIncluded' => true,
            'players' => [['uuid' => self::PLAYER_UUID, 'name' => 'NalaBlu', 'bedrock' => false, 'groups' => $groups]],
        ])->assertOk();
    }

    private function purchase(Product $bundle, int $expectedPrice): TestResponse
    {
        return $this->actingAsPlayer()->post(route('evertalemc.store.purchase', ['paket', $bundle->slug]), ['option' => 'default', 'expected_price' => $expectedPrice]);
    }

    private function actingAsPlayer(): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $this->player->name, 'edition' => 'java']]);
    }
}
