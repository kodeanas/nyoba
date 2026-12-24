<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\OrderStatus;
use App\PaymentGateway;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pesanan store dibayar QRIS lewat Tripay: QR tampil di halaman pesanan, status diambil dari API detail Tripay.
 */
class TripayOrderPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const MERCHANT_CODE = 'T0001';

    private const PRIVATE_KEY = 'tripay-private-TEST';

    private const CREATE_URL = 'https://tripay.co.id/api-sandbox/transaction/create';

    private const DETAIL_URL = 'https://tripay.co.id/api-sandbox/transaction/detail*';

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tripay.merchant_code' => self::MERCHANT_CODE,
            'services.tripay.api_key' => 'tripay-api-TEST',
            'services.tripay.private_key' => self::PRIVATE_KEY,
            'services.tripay.is_production' => false,
            'services.tripay.customer_email_domain' => 'player.evertalemc.id',
            'services.midtrans.server_key' => 'SB-Mid-server-TEST',
            'services.midtrans.client_key' => 'SB-Mid-client-TEST',
            'services.midtrans.is_production' => false,
        ]);

        Http::preventStrayRequests();
        Setting::put(Setting::PAYMENT_GATEWAY, PaymentGateway::Tripay->value);

        $this->seed(ServerSeeder::class);
        $this->player = Player::factory()->create(['name' => 'Nala.Blu']);
    }

    public function test_checkout_creates_a_qris_transaction_at_the_exact_price(): void
    {
        $this->product();
        Http::fake([self::CREATE_URL => Http::response(['success' => true, 'message' => '', 'data' => [
            'reference' => 'DEV-T123', 'status' => 'UNPAID', 'checkout_url' => 'https://tripay.co.id/checkout/DEV-T123',
            'qr_url' => 'https://tripay.co.id/qr/DEV-T123', 'qr_string' => '000201010212', 'fee_merchant' => 1_100,
        ]])]);

        $response = $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'sultan']));

        $order = Order::query()->sole();
        $response->assertRedirect(route('server.orders.show', ['server' => $order->server, 'order' => $order]));

        $this->assertSame([PaymentGateway::Tripay, OrderStatus::AwaitingPayment], [$order->gateway, $order->status]);
        $this->assertSame(['DEV-T123', 'https://tripay.co.id/qr/DEV-T123', 'sandbox', null], [$order->gateway_transaction_id, $order->qr_url, $order->gateway_mode, $order->snap_token]);
        $this->assertSame(1_100, $order->gateway_fee);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::CREATE_URL
            && $request->hasHeader('Authorization', 'Bearer tripay-api-TEST')
            && $request['method'] === 'QRIS'
            && $request['merchant_ref'] === $order->code
            && (int) $request['amount'] === 50_000
            && (int) $request['order_items'][0]['price'] === 50_000
            && $request['order_items'][0]['name'] === 'Tag Sultan'
            && $request['customer_email'] === 'nalablu@player.evertalemc.id'
            && $request['callback_url'] === route('tripay.callback')
            && (int) $request['expired_time'] === $order->expires_at->getTimestamp()
            && $request['signature'] === hash_hmac('sha256', self::MERCHANT_CODE.$order->code.'50000', self::PRIVATE_KEY));
    }

    public function test_show_page_displays_the_qr_and_polls_the_status(): void
    {
        $order = $this->tripayOrder();
        $this->fakeDetailApi($order, 'UNPAID');

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee($order->qr_url, false)
            ->assertSee(route('server.orders.status', ['server' => $order->server, 'order' => $order]), false)
            ->assertDontSee('data-snap-checkout', false);
    }

    public function test_tripay_error_cancels_the_order(): void
    {
        $this->product();
        Http::fake([self::CREATE_URL => Http::response(['success' => false, 'message' => 'Payment channel is not enabled'], 400)]);

        $this->actingAsPlayer($this->player)->from(route('server.store'))
            ->post(route('server.store.purchase', ['tags', 'sultan']))
            ->assertRedirect(route('server.store'))
            ->assertSessionHas('error');

        $this->assertSame(OrderStatus::Cancelled, Order::query()->sole()->status);
    }

    public function test_unfinished_midtrans_payment_is_not_reused_after_switching_to_tripay(): void
    {
        $product = $this->product();
        Order::factory()->for($this->player)->awaitingPayment()->create(['product_id' => $product->id, 'price' => 50_000]);
        Http::fake([self::CREATE_URL => Http::response(['success' => true, 'data' => ['reference' => 'DEV-T9', 'status' => 'UNPAID', 'qr_url' => 'https://tripay.co.id/qr/DEV-T9']])]);

        $this->actingAsPlayer($this->player)->post(route('server.store.purchase', ['tags', 'sultan']));

        $this->assertSame(2, Order::query()->count());
        $this->assertSame('DEV-T9', Order::query()->latest('id')->first()->gateway_transaction_id);
    }

    public function test_paid_callback_marks_the_order_paid_once(): void
    {
        $order = $this->tripayOrder();
        $this->fakeDetailApi($order, 'PAID', ['fee_merchant' => 1_250]);

        $this->sendCallback($order, 'PAID')->assertOk()->assertExactJson(['success' => true]);
        $this->sendCallback($order, 'PAID')->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(['paid', 'qris'], [$order->gateway_status, $order->payment_type]);
        $this->assertSame(1_250, $order->gateway_fee);
        $this->assertNotNull($order->paid_at);
    }

    public function test_callback_with_a_bad_signature_is_rejected(): void
    {
        $order = $this->tripayOrder();

        $this->sendCallback($order, 'PAID', signature: hash_hmac('sha256', 'lain', 'kunci-palsu'))->assertForbidden();

        $this->assertSame(OrderStatus::AwaitingPayment, $order->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_order_follows_the_detail_api_not_the_callback_body(): void
    {
        $order = $this->tripayOrder();
        $this->fakeDetailApi($order, 'UNPAID');

        $this->sendCallback($order, 'PAID')->assertOk();

        $this->assertSame(OrderStatus::AwaitingPayment, $order->refresh()->status);
    }

    public function test_mismatched_amount_is_not_marked_paid(): void
    {
        $order = $this->tripayOrder();
        $this->fakeDetailApi($order, 'PAID', ['amount' => 1_000]);

        $this->sendCallback($order, 'PAID');

        $this->assertSame(OrderStatus::AwaitingPayment, $order->refresh()->status);
        $this->assertStringContainsString('Tripay tidak cocok', $order->admin_note);
    }

    public function test_expired_payment_cancels_the_order(): void
    {
        $order = $this->tripayOrder();
        $this->fakeDetailApi($order, 'EXPIRED');

        $this->sendCallback($order, 'EXPIRED');

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
    }

    public function test_refund_after_payment_rejects_the_order(): void
    {
        $order = $this->tripayOrder();
        Http::fake([self::DETAIL_URL => Http::sequence()
            ->push(['success' => true, 'data' => $this->transactionDetail($order, 'PAID')])
            ->push(['success' => true, 'data' => $this->transactionDetail($order, 'REFUND')])]);

        $this->sendCallback($order, 'PAID');
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);

        $this->sendCallback($order, 'REFUND');

        $this->assertSame(OrderStatus::Rejected, $order->refresh()->status);
    }

    public function test_unknown_transaction_callback_is_acknowledged(): void
    {
        $this->sendCallback('EVT-TIDAKADA', 'PAID')->assertOk()->assertExactJson(['success' => true]);
    }

    public function test_status_endpoint_reports_a_payment_and_only_to_its_owner(): void
    {
        $order = $this->tripayOrder();
        $this->fakeDetailApi($order, 'PAID');

        $this->actingAsPlayer(Player::factory()->create())->getJson(route('server.orders.status', ['server' => $order->server, 'order' => $order]))->assertNotFound();

        $this->actingAsPlayer($this->player)->getJson(route('server.orders.status', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertExactJson(['status' => OrderStatus::Pending->value]);
    }

    public function test_old_midtrans_orders_are_still_checked_with_midtrans(): void
    {
        $midtransOrder = Order::factory()->for($this->player)->awaitingPayment()->overdue()->create(['price' => 25_000]);
        $tripayOrder = $this->tripayOrder(['expires_at' => now()->subMinutes(10)]);

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$midtransOrder->code}/status" => Http::response(['status_code' => '404']),
            self::DETAIL_URL => Http::response(['success' => true, 'data' => $this->transactionDetail($tripayOrder, 'EXPIRED')]),
        ]);

        $this->artisan('pembayaran:sinkron')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $midtransOrder->refresh()->status);
        $this->assertSame(OrderStatus::Cancelled, $tripayOrder->refresh()->status);
    }

    public function test_admin_switches_the_payment_gateway_in_global_setting(): void
    {
        Setting::put(Setting::PAYMENT_GATEWAY, PaymentGateway::Midtrans->value);
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings', ['tab' => 'pembayaran']))
            ->assertOk()
            ->assertSee(route('tripay.callback'))
            ->assertSee(route('midtrans.notification'));

        $this->put(route('admin.settings.update'), ['tab' => 'pembayaran', 'payment_gateway' => 'tripay'])
            ->assertRedirect(route('admin.settings', ['tab' => 'pembayaran']));

        $this->assertSame(PaymentGateway::Tripay, PaymentGateway::active());
    }

    public function test_gateway_without_keys_cannot_be_activated(): void
    {
        Setting::put(Setting::PAYMENT_GATEWAY, PaymentGateway::Midtrans->value);
        config(['services.tripay.api_key' => null]);
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.settings.update'), ['tab' => 'pembayaran', 'payment_gateway' => 'tripay'])
            ->assertSessionHasErrors('payment_gateway');

        $this->assertSame(PaymentGateway::Midtrans, PaymentGateway::active());
    }

    private function actingAsPlayer(Player $player): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
    }

    private function product(): Product
    {
        $category = ProductCategory::factory()->create([
            'server_id' => Server::query()->where('slug', 'evertalemc')->value('id'),
            'slug' => 'tags',
        ]);

        return Product::factory()->for($category, 'category')->create(['name' => 'Tag Sultan', 'slug' => 'sultan', 'price' => 50_000]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function tripayOrder(array $attributes = []): Order
    {
        return Order::factory()->tripay()->for($this->player)->create(['price' => 50_000, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function transactionDetail(Order $order, string $status, array $overrides = []): array
    {
        return [
            'reference' => $order->gateway_transaction_id,
            'merchant_ref' => $order->code,
            'payment_method' => 'QRIS',
            'amount' => $order->price,
            'fee_merchant' => 1_100,
            'fee_customer' => 0,
            'total_fee' => 1_100,
            'amount_received' => $order->price - 1_100,
            'status' => $status,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeDetailApi(Order $order, string $status, array $overrides = []): void
    {
        Http::fake([self::DETAIL_URL => Http::response(['success' => true, 'message' => '', 'data' => $this->transactionDetail($order, $status, $overrides)])]);
    }

    /**
     * Callback dengan signature yang benar (HMAC-SHA256 isi mentah + private key).
     */
    private function sendCallback(Order|string $order, string $status, ?string $signature = null): TestResponse
    {
        $merchantRef = $order instanceof Order ? $order->code : $order;
        $body = json_encode(['reference' => 'DEV-T1', 'merchant_ref' => $merchantRef, 'payment_method_code' => 'QRIS', 'total_amount' => 50_000, 'status' => $status]);

        return $this->call('POST', route('tripay.callback'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
            'HTTP_X_CALLBACK_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, self::PRIVATE_KEY),
        ], content: $body);
    }
}
