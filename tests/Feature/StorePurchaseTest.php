<?php

namespace Tests\Feature;

use App\CoinTransactionType;
use App\FulfillmentMode;
use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\Setting;
use App\OrderStatus;
use App\ProductDisplayType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorePurchaseTest extends TestCase
{
    use RefreshDatabase;

    private Player $player;

    private ProductCategory $tagCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc']);
        $this->tagCategory = ProductCategory::factory()->for($server)->ofType(ProductDisplayType::Cosmetic)->create(['name' => 'Tags', 'slug' => 'tags']);
        $this->player = Player::factory()->withCoins(100)->create(['name' => 'NalaBlu', 'edition' => 'bedrock']);
    }

    private function actingAsPlayer(Player $player): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
    }

    private function customTag(): Product
    {
        return Product::factory()->for($this->tagCategory, 'category')->custom()->create([
            'name' => 'Custom Tag', 'slug' => 'custom-tag', 'price_coins' => 50,
        ]);
    }

    public function test_buying_a_custom_product_deducts_coins_and_creates_a_pending_order(): void
    {
        $this->customTag();

        $response = $this->actingAsPlayer($this->player)->post(route('evertalemc.store.purchase', ['tags', 'custom-tag']), [
            'custom' => ['teks-tag' => ' [Naga] ', 'warna' => '#ff0000', 'catatan' => ''],
        ]);

        $order = Order::query()->sole();
        $response->assertRedirect(route('evertalemc.orders.show', $order));
        $this->assertSame(50, $this->player->refresh()->coin_balance);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(FulfillmentMode::Manual, $order->fulfillment_mode);
        $this->assertSame(['Custom Tag', 'Tags', 50], [$order->product_name, $order->category_name, $order->price_coins]);
        $this->assertSame([
            ['label' => 'Teks tag', 'type' => 'text', 'value' => '[Naga]'],
            ['label' => 'Warna', 'type' => 'color', 'value' => '#ff0000'],
        ], $order->custom_inputs);
        $this->assertMatchesRegularExpression('/^EVT-[2-9A-HJKMNP-Z]{6}$/', $order->code);

        $transaction = $this->player->coinTransactions()->sole();
        $this->assertSame([-50, 50, CoinTransactionType::Purchase], [$transaction->amount, $transaction->balance_after, $transaction->type]);
        $this->assertTrue($transaction->reference->is($order));

        $this->actingAsPlayer($this->player)->withSession(['status' => 'Kirim kode pesanan ke WhatsApp admin supaya segera diproses.'])
            ->get(route('evertalemc.orders.show', $order))
            ->assertOk()
            ->assertSee('data-alert-title="Pembayaran berhasil!" data-alert-icon="success"', false);
    }

    public function test_purchase_with_insufficient_coins_is_rejected(): void
    {
        Product::factory()->for($this->tagCategory, 'category')->create(['slug' => 'sultan', 'price_coins' => 150]);

        $this->actingAsPlayer($this->player)->post(route('evertalemc.store.purchase', ['tags', 'sultan']))
            ->assertSessionHasErrors('coins');

        $this->assertSame(100, $this->player->refresh()->coin_balance);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_custom_fields_are_validated(): void
    {
        $this->customTag();

        $this->actingAsPlayer($this->player)->post(route('evertalemc.store.purchase', ['tags', 'custom-tag']), [
            'custom' => ['teks-tag' => '', 'warna' => 'merah'],
        ])->assertSessionHasErrors(['custom.teks-tag', 'custom.warna']);

        $this->assertSame(100, $this->player->refresh()->coin_balance);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_guest_cannot_purchase(): void
    {
        $this->customTag();

        $this->post(route('evertalemc.store.purchase', ['tags', 'custom-tag']), ['custom' => ['teks-tag' => 'x', 'warna' => '#ffffff']])
            ->assertRedirect(route('evertalemc.store'));

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_detail_page_of_a_custom_product_shows_its_form(): void
    {
        $this->customTag();

        $this->actingAsPlayer($this->player)->get(route('evertalemc.store.product', ['tags', 'custom-tag']))
            ->assertOk()
            ->assertSee('Custom · diproses admin')
            ->assertSee('name="custom[teks-tag]"', false)
            ->assertSee('name="custom[warna]"', false)
            ->assertSee('action="'.route('evertalemc.store.purchase', ['tags', 'custom-tag']).'"', false);
    }

    public function test_order_page_shows_the_code_and_a_prefilled_whatsapp_link(): void
    {
        Setting::put(Setting::WHATSAPP_ADMIN_NUMBER, '6281234567890');
        $order = Order::factory()->for($this->player)->create();

        $this->actingAsPlayer($this->player)->get(route('evertalemc.orders.show', $order))
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('Kirim ke WhatsApp Admin')
            ->assertSee('https://wa.me/6281234567890?text=', false)
            ->assertSee(rawurlencode("Kode: {$order->code}"), false);
    }

    public function test_order_page_explains_when_no_whatsapp_number_is_set(): void
    {
        $order = Order::factory()->for($this->player)->create();

        $this->actingAsPlayer($this->player)->get(route('evertalemc.orders.show', $order))
            ->assertOk()
            ->assertDontSee('Kirim ke WhatsApp Admin')
            ->assertSee('Nomor WhatsApp admin belum tersedia');
    }

    public function test_my_orders_lists_only_the_players_own_orders(): void
    {
        $ownOrder = Order::factory()->for($this->player)->create();
        $otherOrder = Order::factory()->create();

        $this->actingAsPlayer($this->player)->get(route('evertalemc.orders.index'))
            ->assertOk()
            ->assertSee($ownOrder->code)
            ->assertDontSee($otherOrder->code);
    }

    public function test_another_players_order_is_not_found(): void
    {
        $otherOrder = Order::factory()->create();

        $this->actingAsPlayer($this->player)->get(route('evertalemc.orders.show', $otherOrder))->assertNotFound();
    }

    public function test_rejected_order_shows_the_reason_and_refund(): void
    {
        $order = Order::factory()->for($this->player)->rejected()->create();

        $this->actingAsPlayer($this->player)->get(route('evertalemc.orders.show', $order))
            ->assertOk()
            ->assertSee('Coin sudah dikembalikan')
            ->assertSee('Nama mengandung kata kasar.');
    }
}
