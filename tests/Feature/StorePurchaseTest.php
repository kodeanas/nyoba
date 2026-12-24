<?php

namespace Tests\Feature;

use App\FulfillmentMode;
use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\Setting;
use App\OrderStatus;
use App\PaymentGateway;
use App\ProductDisplayType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PaysOrders;
use Tests\TestCase;

class StorePurchaseTest extends TestCase
{
    use PaysOrders;
    use RefreshDatabase;

    private Player $player;

    private ProductCategory $tagCategory;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->enableMidtransSandbox();

        $server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc']);
        $this->tagCategory = ProductCategory::factory()->for($server)->ofType(ProductDisplayType::Cosmetic)->create(['name' => 'Tags', 'slug' => 'tags']);
        $this->player = Player::factory()->create(['name' => 'NalaBlu', 'edition' => 'bedrock']);
    }

    private function actingAsPlayer(Player $player): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
    }

    private function customTag(): Product
    {
        return Product::factory()->for($this->tagCategory, 'category')->custom()->create([
            'name' => 'Custom Tag', 'slug' => 'custom-tag', 'price' => 50_000,
        ]);
    }

    public function test_buying_a_custom_product_creates_an_order_awaiting_a_qris_payment(): void
    {
        $this->customTag();

        $response = $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'custom-tag']), [
            'custom' => ['teks-tag' => ' [Naga] ', 'warna' => '#ff0000', 'catatan' => ''],
        ]);

        $order = Order::query()->sole();
        $response->assertRedirect(route('server.orders.show', ['server' => $order->server, 'order' => $order]));
        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertSame(FulfillmentMode::Manual, $order->fulfillment_mode);
        $this->assertSame(['Custom Tag', 'Tags', 50_000], [$order->product_name, $order->category_name, $order->price]);
        $this->assertSame([PaymentGateway::Midtrans, 'snap-token-test', null], [$order->gateway, $order->snap_token, $order->paid_at]);
        $this->assertSame([
            ['label' => 'Teks tag', 'type' => 'text', 'value' => '[Naga]'],
            ['label' => 'Warna', 'type' => 'color', 'value' => '#ff0000'],
        ], $order->custom_inputs);
        $this->assertMatchesRegularExpression('/^EVT-[2-9A-HJKMNP-Z]{6}$/', $order->code);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::SNAP_URL
            && $request['transaction_details']['order_id'] === $order->code
            && (int) $request['transaction_details']['gross_amount'] === 50_000);

        $this->assertSame(OrderStatus::Pending, $this->payOrder($order)->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNull($order->delivery);
    }

    public function test_purchase_is_refused_while_no_payment_gateway_is_configured(): void
    {
        config(['services.midtrans.server_key' => null]);
        $this->customTag();

        $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'custom-tag']), [
            'custom' => ['teks-tag' => '[Naga]', 'warna' => '#ff0000'],
        ])->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_free_product_is_paid_at_once_without_a_payment_gateway(): void
    {
        config(['services.midtrans.server_key' => null]);
        Product::factory()->for($this->tagCategory, 'category')->create(['slug' => 'gratis', 'price' => 0]);

        $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'gratis']));

        $order = Order::query()->sole();
        $this->assertSame([OrderStatus::Pending, 0, null], [$order->status, $order->price, $order->gateway]);
        Http::assertNothingSent();
    }

    public function test_reopening_checkout_for_the_same_product_reuses_the_unfinished_payment(): void
    {
        $product = Product::factory()->for($this->tagCategory, 'category')->create(['slug' => 'sultan', 'price' => 150_000]);
        $existing = Order::factory()->for($this->player)->awaitingPayment()->create([
            'product_id' => $product->id, 'price' => 150_000, 'snap_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/abc',
        ]);

        $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'sultan']))
            ->assertRedirect(route('server.orders.show', ['server' => $existing->server, 'order' => $existing]));

        $this->assertDatabaseCount('orders', 1);
        Http::assertNothingSent();
    }

    public function test_midtrans_error_cancels_the_order(): void
    {
        $this->replaceSnapResponse(Http::response(['error_messages' => ['Access denied']], 401));
        Product::factory()->for($this->tagCategory, 'category')->create(['slug' => 'sultan', 'price' => 150_000]);

        $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'sultan']))
            ->assertSessionHas('error');

        $this->assertSame(OrderStatus::Cancelled, Order::query()->sole()->status);
    }

    public function test_custom_fields_are_validated(): void
    {
        $this->customTag();

        $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'custom-tag']), [
            'custom' => ['teks-tag' => '', 'warna' => 'merah'],
        ])->assertSessionHasErrors(['custom.teks-tag', 'custom.warna']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_guest_cannot_purchase(): void
    {
        $this->customTag();

        $this->post(route('server.store.purchase', ['tags', 'custom-tag']), ['custom' => ['teks-tag' => 'x', 'warna' => '#ffffff']])
            ->assertRedirect(route('server.store'));

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_detail_page_of_a_custom_product_shows_its_form(): void
    {
        $this->customTag();

        $this->actingAsPlayer($this->player)->get(route('server.store.product', ['tags', 'custom-tag']))
            ->assertOk()
            ->assertSee('Custom · diproses admin')
            ->assertSee('name="custom[teks-tag]"', false)
            ->assertSee('name="custom[warna]"', false)
            ->assertSee('action="'.route('server.store.purchase', ['tags', 'custom-tag']).'"', false);
    }

    public function test_order_page_shows_the_code_and_a_prefilled_whatsapp_link(): void
    {
        Setting::put(Setting::WHATSAPP_ADMIN_NUMBER, '6281234567890');
        $order = Order::factory()->for($this->player)->create();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('Kirim ke WhatsApp Admin')
            ->assertSee('https://wa.me/6281234567890?text=', false)
            ->assertSee(rawurlencode("Kode: {$order->code}"), false);
    }

    public function test_order_page_explains_when_no_whatsapp_number_is_set(): void
    {
        Setting::put(Setting::WHATSAPP_ADMIN_NUMBER, '');
        $order = Order::factory()->for($this->player)->create();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertDontSee('Kirim ke WhatsApp Admin')
            ->assertSee('Nomor WhatsApp admin belum tersedia');
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function orderStates(): array
    {
        return [
            'menunggu pembayaran' => ['awaitingPayment'],
            'dibayar' => [null],
            'selesai' => ['completed'],
        ];
    }

    #[DataProvider('orderStates')]
    public function test_order_page_offers_whatsapp_help_with_the_order_code(?string $state): void
    {
        Http::fake(['api.sandbox.midtrans.com/v2/*' => Http::response(['transaction_status' => 'pending', 'status_code' => '201'])]);
        $factory = Order::factory()->for($this->player);
        $order = ($state === null ? $factory : $factory->{$state}())->create();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee('Bingung atau ada kendala?')
            ->assertSee('085855249767')
            ->assertSee('https://wa.me/6285855249767?text='.rawurlencode("Halo Admin Evertale, saya butuh bantuan soal pesanan {$order->code}"), false);
    }

    public function test_whatsapp_help_is_hidden_when_the_number_is_cleared(): void
    {
        Http::fake(['api.sandbox.midtrans.com/v2/*' => Http::response(['transaction_status' => 'pending', 'status_code' => '201'])]);
        Setting::put(Setting::WHATSAPP_ADMIN_NUMBER, '');
        $order = Order::factory()->for($this->player)->awaitingPayment()->create();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertDontSee('Bingung atau ada kendala?');
    }

    public function test_my_orders_lists_only_the_players_own_orders(): void
    {
        $ownOrder = Order::factory()->for($this->player)->create();
        $otherOrder = Order::factory()->create();

        $this->actingAsPlayer($this->player)->get(route('server.orders.index'))
            ->assertOk()
            ->assertSee($ownOrder->code)
            ->assertDontSee($otherOrder->code);
    }

    public function test_another_players_order_is_not_found(): void
    {
        $otherOrder = Order::factory()->create();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $otherOrder->server, 'order' => $otherOrder]))->assertNotFound();
    }

    public function test_rejected_order_shows_the_reason_and_the_manual_refund(): void
    {
        $order = Order::factory()->for($this->player)->rejected()->create();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee('Admin akan mengembalikan Rp50.000 ke kamu secara manual')
            ->assertSee('Nama mengandung kata kasar.');
    }
}
