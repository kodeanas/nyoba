<?php

namespace Tests\Feature;

use App\FulfillmentMode;
use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\ProductDisplayType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PaysOrders;
use Tests\TestCase;

class CustomBalanceTest extends TestCase
{
    use PaysOrders;
    use RefreshDatabase;

    private ProductCategory $balanceCategory;

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->enableMidtransSandbox();

        $server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc']);
        $this->balanceCategory = ProductCategory::factory()->for($server)->ofType(ProductDisplayType::Currency)->create(['name' => 'Balance', 'slug' => 'balance']);
        $this->player = Player::factory()->create(['name' => 'Panda', 'edition' => 'java']);
    }

    private function customBalance(): Product
    {
        return Product::factory()->for($this->balanceCategory, 'category')->create([
            'name' => 'Custom Balance',
            'slug' => 'custom-balance',
            'price' => 5_000,
            'discount_type' => null,
            'discount_value' => null,
            'fulfillment_mode' => FulfillmentMode::Automatic,
            'delivery_commands' => ['eco give {player} {amount}'],
            'type_attributes' => ['custom_amount' => true, 'balance_per_thousand' => 2_500, 'min_price' => 5_000, 'max_price' => 500_000],
        ]);
    }

    private function buy(array $payload): TestResponse
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'Panda', 'edition' => 'java']])
            ->from(route('evertalemc.store.product', ['balance', 'custom-balance']))
            ->post(route('evertalemc.store.purchase', ['balance', 'custom-balance']), $payload);
    }

    public function test_player_pays_the_typed_amount_and_gets_balance_from_the_rate(): void
    {
        $this->customBalance();

        $this->buy(['custom_price' => 15_000])->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(15_000, $order->price);
        $this->assertSame('Custom Balance ($37.500)', $order->product_name);
        $this->assertSame('$37.500', $order->option_label);
        $this->assertSame(['eco give {player} 37500'], $order->delivery_commands);

        $this->payOrder($order);
        $this->assertSame(['eco give Panda 37500'], $order->fresh()->delivery->commands);
    }

    public function test_amount_outside_the_limits_is_rejected(): void
    {
        $this->customBalance();

        $this->buy(['custom_price' => 4_999])->assertSessionHasErrors(['custom_price' => 'Nominal minimal Rp5.000.']);
        $this->buy(['custom_price' => 500_001])->assertSessionHasErrors(['custom_price' => 'Nominal maksimal Rp500.000.']);
        $this->buy([])->assertSessionHasErrors('custom_price');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_each_amount_is_a_separate_unfinished_payment(): void
    {
        $this->customBalance();

        $this->buy(['custom_price' => 10_000]);
        $this->buy(['custom_price' => 20_000]);
        $this->buy(['custom_price' => 10_000])->assertSessionHas('status');

        $this->assertSame([10_000, 20_000], Order::query()->orderBy('id')->pluck('price')->all());
    }

    public function test_fixed_balance_package_fills_in_its_amount_placeholder(): void
    {
        $package = Product::factory()->for($this->balanceCategory, 'category')->create([
            'slug' => 'brankas', 'delivery_commands' => ['eco give {player} {amount}'], 'type_attributes' => ['amount' => 150_000],
        ]);

        $this->assertSame(['eco give {player} 150000'], $package->purchaseOptions()[0]->deliveryCommands);
    }

    public function test_store_shows_the_rate_and_the_amount_field(): void
    {
        $this->customBalance();
        $session = [StoreAccessController::SESSION_KEY => ['name' => 'Panda', 'edition' => 'java']];

        $this->withSession($session)->get(route('evertalemc.store.category', 'balance'))
            ->assertOk()
            ->assertSee('Nominal bebas')
            ->assertSee('Rp1.000 = $2.500', false);

        $this->withSession($session)->get(route('evertalemc.store.product', ['balance', 'custom-balance']))
            ->assertOk()
            ->assertSee('name="custom_price"', false)
            ->assertSee('Rp5.000 – Rp500.000', false)
            ->assertDontSee('name="expected_price"', false);
    }

    public function test_admin_can_create_a_custom_balance_product(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.products.store'), [
            'product_category_id' => $this->balanceCategory->id,
            'name' => 'Custom Balance',
            'price' => '',
            'discount_type' => 'percent',
            'discount_value' => 50,
            'fulfillment_mode' => 'automatic',
            'delivery_commands' => 'eco give {player} {amount}',
            'is_active' => '1',
            'sort_order' => 1,
            'type_attributes' => ['custom_amount' => '1', 'balance_per_thousand' => 2500, 'min_price' => 5000, 'max_price' => 500000, 'amount' => 99],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->sole();
        $this->assertTrue($product->isCustomBalance());
        $this->assertSame([5_000, null], [$product->price, $product->discount_type]);
        $this->assertSame(['custom_amount' => true, 'balance_per_thousand' => 2500, 'min_price' => 5000, 'max_price' => 500000], $product->type_attributes);
    }

    public function test_admin_limits_are_validated(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.products.store'), [
            'product_category_id' => $this->balanceCategory->id,
            'name' => 'Custom Balance',
            'fulfillment_mode' => 'automatic',
            'delivery_commands' => 'eco give {player} {amount}',
            'type_attributes' => ['custom_amount' => '1', 'balance_per_thousand' => '', 'min_price' => 500, 'max_price' => 400],
        ])->assertSessionHasErrors(['type_attributes.balance_per_thousand', 'type_attributes.min_price', 'type_attributes.max_price']);

        $this->assertDatabaseCount('products', 0);
    }
}
