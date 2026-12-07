<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\ProductDisplayType;
use App\ProductOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductDurationOptionsTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    private ProductCategory $rankCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
        $this->rankCategory = ProductCategory::factory()->for($this->server)->ofType(ProductDisplayType::Rank)
            ->withDurationOptions()->create(['name' => 'Rank', 'slug' => 'rank']);
    }

    public function test_admin_sets_duration_options_on_a_category(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload(['duration_days_list' => '90, 30 ,60', 'has_permanent_option' => '1']))
            ->assertSessionHasNoErrors();

        $category = $this->rankCategory->refresh();
        $this->assertSame([30, 60, 90, null], $category->durationOptionDays());
        $this->assertSame('30 hari · 60 hari · 90 hari · Permanen', $category->durationOptionsSummary());

        $this->put(route('admin.product-categories.update', $category), $this->categoryPayload(['duration_days_list' => '', 'has_permanent_option' => '0']))
            ->assertSessionHasNoErrors();
        $this->assertFalse($category->refresh()->hasDurationOptions());
    }

    public function test_duration_options_need_at_least_two_valid_choices(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload(['duration_days_list' => '30', 'has_permanent_option' => '0']))
            ->assertSessionHasErrors('duration_options');
        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload(['duration_days_list' => '', 'has_permanent_option' => '1']))
            ->assertSessionHasErrors('duration_options');
        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload(['duration_days_list' => '30, sebulan']))
            ->assertSessionHasErrors('duration_options.1');
        $this->put(route('admin.product-categories.update', $this->rankCategory), $this->categoryPayload(['duration_days_list' => '30, 30']))
            ->assertSessionHasErrors('duration_options.0');
    }

    public function test_admin_prices_each_duration_and_leaves_unsold_durations_empty(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('admin.products.store'), $this->productPayload([
                'duration_prices' => [
                    '30' => ['price_coins' => '60', 'discount_type' => '', 'discount_value' => '', 'delivery_commands' => "lp user {player} parent addtemp vip 30d accumulate\n"],
                    '60' => ['price_coins' => '', 'discount_type' => '', 'discount_value' => '', 'delivery_commands' => ''],
                    'permanen' => ['price_coins' => '200', 'discount_type' => 'percent', 'discount_value' => '25', 'delivery_commands' => 'lp user {player} parent set vip'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $product = Product::query()->sole();
        $this->assertSame(60, $product->price_coins);
        $this->assertSame(['30', 'permanen'], array_map(fn (ProductOption $option): string => $option->key, $product->purchaseOptions()));

        $permanent = $product->findPurchaseOption('permanen');
        $this->assertSame([200, 150, '-25%'], [$permanent->priceCoins, $permanent->finalPriceCoins(), $permanent->discountLabel()]);
        $this->assertSame(['lp user {player} parent set vip'], $permanent->deliveryCommands);
        $this->assertSame('30 hari · Permanen', $product->purchaseOptionsSummary());
    }

    public function test_product_form_shows_a_price_row_per_duration_of_the_category(): void
    {
        $product = $this->vipProduct();

        $this->actingAs(User::factory()->create())
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('Harga per durasi')
            ->assertSee('name="duration_prices[30][price_coins]" type="number" min="1" value="60"', false)
            ->assertSee('name="duration_prices[60][price_coins]" type="number" min="1" value=""', false)
            ->assertSee('lp user {player} parent set vip');
    }

    public function test_duration_prices_are_validated(): void
    {
        $this->actingAs(User::factory()->create());
        $emptyRow = ['price_coins' => '', 'discount_type' => '', 'discount_value' => '', 'delivery_commands' => ''];

        $this->post(route('admin.products.store'), $this->productPayload(['duration_prices' => ['30' => $emptyRow, '60' => $emptyRow, 'permanen' => $emptyRow]]))
            ->assertSessionHasErrors('duration_prices');

        $this->post(route('admin.products.store'), $this->productPayload(['duration_prices' => [
            '30' => [...$emptyRow, 'price_coins' => '60'],
            'permanen' => [...$emptyRow, 'price_coins' => '200', 'discount_type' => 'fixed', 'discount_value' => '200', 'delivery_commands' => 'lp user {player} parent set vip'],
        ]]))->assertSessionHasErrors(['duration_prices.30.delivery_commands', 'duration_prices.permanen.discount_value']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_page_lets_the_player_choose_a_duration(): void
    {
        $this->vipProduct();

        $this->actingAsPlayer($this->player())
            ->get(route('evertalemc.store.product', ['rank', 'vip']))
            ->assertOk()
            ->assertSee('Pilih durasi')
            ->assertSeeInOrder(['30 hari', '60 Coin', 'Permanen', '200 Coin'])
            ->assertSee('name="option" value="30"', false)
            ->assertSee('name="option" value="permanen" class="sr-only" checked', false);

        $this->get(route('evertalemc.store.category', 'rank'))
            ->assertOk()
            ->assertSee('mulai')
            ->assertSee('30 hari · Permanen');
    }

    public function test_buying_a_duration_charges_its_price_and_sends_its_commands(): void
    {
        $this->vipProduct();
        $player = $this->player();

        $this->actingAsPlayer($player)
            ->post(route('evertalemc.store.purchase', ['rank', 'vip']), ['option' => '30'])
            ->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(['VIP (30 hari)', '30 hari', 60], [$order->product_name, $order->option_label, $order->price_coins]);
        $this->assertSame(240, $player->refresh()->coin_balance);
        $this->assertSame(['lp user NalaBlu parent addtemp vip 30d accumulate'], $order->delivery->commands);
        $this->assertSame('Beli VIP (30 hari) ('.$order->code.')', $player->coinTransactions()->sole()->description);
    }

    public function test_a_duration_must_be_chosen_from_the_ones_on_sale(): void
    {
        $this->vipProduct();
        $player = $this->player();

        $this->actingAsPlayer($player)->post(route('evertalemc.store.purchase', ['rank', 'vip']))
            ->assertSessionHasErrors(['option' => 'Pilih durasi dulu.']);
        $this->actingAsPlayer($player)->post(route('evertalemc.store.purchase', ['rank', 'vip']), ['option' => '60'])
            ->assertSessionHasErrors('option');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(300, $player->refresh()->coin_balance);
    }

    public function test_product_without_duration_prices_keeps_selling_at_its_own_price(): void
    {
        $product = Product::factory()->for($this->rankCategory, 'category')->create([
            'name' => 'Lama', 'slug' => 'lama', 'price_coins' => 80, 'delivery_commands' => ['lp user {player} parent set lama'],
        ]);

        $this->assertFalse($product->hasDurationOptions());

        $this->actingAsPlayer($this->player())
            ->post(route('evertalemc.store.purchase', ['rank', 'lama']))
            ->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(['Lama', null, 80], [$order->product_name, $order->option_label, $order->price_coins]);
    }

    private function vipProduct(): Product
    {
        return Product::factory()->for($this->rankCategory, 'category')->withDurationPrices(['30' => 60, 'permanen' => 200])->create([
            'name' => 'VIP', 'slug' => 'vip', 'price_coins' => 60,
        ]);
    }

    private function player(): Player
    {
        return Player::factory()->withCoins(300)->create(['name' => 'NalaBlu', 'edition' => 'java']);
    }

    private function actingAsPlayer(Player $player): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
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
            'duration_days_list' => '30, 60',
            'has_permanent_option' => '1',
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
            'name' => 'VIP',
            'slug' => '',
            'benefits' => 'Prefix [VIP]',
            'fulfillment_mode' => 'automatic',
            'sort_order' => 1,
            'is_active' => '1',
            'type_attributes' => ['tier' => 1, 'color' => '#f8d045'],
            ...$overrides,
        ];
    }
}
