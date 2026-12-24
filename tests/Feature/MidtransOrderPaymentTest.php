<?php

namespace Tests\Feature;

use App\DeliveryStatus;
use App\FulfillmentMode;
use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PaysOrders;
use Tests\TestCase;

/**
 * Pesanan store dibayar QRIS lewat Midtrans Snap: notifikasi hanya pemicu, status diambil dari Status API Midtrans.
 */
class MidtransOrderPaymentTest extends TestCase
{
    use PaysOrders;
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-TEST';

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableMidtransSandbox(fakeSnapToken: false);
        Http::preventStrayRequests();

        $this->player = Player::factory()->create(['name' => 'NalaBlu']);
    }

    public function test_show_page_opens_the_snap_popup(): void
    {
        $order = $this->unpaidOrder(['snap_token' => 'snap-token-abc']);
        $this->fakeStatusApiNotFound();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee('data-snap-token="snap-token-abc"', false)
            ->assertSee('https://app.sandbox.midtrans.com/snap/snap.js', false)
            ->assertSee('Bayar dengan QRIS')
            ->assertSee('Rp50.000');
    }

    public function test_payment_from_another_midtrans_mode_cannot_be_continued(): void
    {
        $order = $this->unpaidOrder(['snap_redirect_url' => 'https://app.midtrans.com/snap/v4/redirection/old-token']);
        $this->fakeStatusApiNotFound();

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertDontSee('data-snap-token', false)
            ->assertSee('Pembayaran ini sudah tidak bisa dilanjutkan');
    }

    public function test_settlement_notification_marks_the_order_paid_and_queues_the_delivery_once(): void
    {
        $order = $this->unpaidOrder([
            'fulfillment_mode' => FulfillmentMode::Automatic,
            'delivery_commands' => ['lp user NalaBlu parent set vip'],
        ]);
        $this->fakeStatusApi($order, 'settlement');

        $this->sendNotification($order, 'settlement')->assertOk();
        $this->sendNotification($order, 'settlement')->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(['settlement', 'qris'], [$order->gateway_status, $order->payment_type]);
        $this->assertSame(1, $order->delivery()->count());
        $this->assertSame(['lp user NalaBlu parent set vip'], $order->delivery->commands);
    }

    public function test_notifications_can_be_signed_with_a_separate_signature_secret_key(): void
    {
        config(['services.midtrans.signature_key' => 'Mid-server-SIGNATURE']);
        $order = $this->unpaidOrder();
        $this->fakeStatusApi($order, 'settlement');
        $payload = $this->gatewayStatus($order, 'settlement');
        $sign = fn (string $key): string => hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$key);

        $this->postJson(route('midtrans.notification'), [...$payload, 'signature_key' => $sign(self::SERVER_KEY)])->assertForbidden();
        $this->postJson(route('midtrans.notification'), [...$payload, 'signature_key' => $sign('Mid-server-SIGNATURE')])->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_notification_with_a_bad_signature_is_rejected(): void
    {
        $order = $this->unpaidOrder();

        $this->sendNotification($order, 'settlement', str_repeat('a', 128))->assertForbidden();

        $this->assertSame(OrderStatus::AwaitingPayment, $order->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_order_follows_the_status_api_not_the_notification_body(): void
    {
        $order = $this->unpaidOrder();
        $this->fakeStatusApi($order, 'pending');

        $this->sendNotification($order, 'settlement')->assertOk();

        $this->assertSame(OrderStatus::AwaitingPayment, $order->refresh()->status);
        $this->assertNull($order->paid_at);
    }

    public function test_mismatched_amount_is_not_marked_paid(): void
    {
        $order = $this->unpaidOrder();
        $this->fakeStatusApi($order, 'settlement', ['gross_amount' => '1000.00']);

        $order->syncWithGateway();

        $this->assertSame(OrderStatus::AwaitingPayment, $order->refresh()->status);
        $this->assertStringContainsString('tidak cocok', $order->admin_note);
    }

    public function test_expired_payment_cancels_the_order(): void
    {
        $order = $this->unpaidOrder();
        $this->fakeStatusApi($order, 'expire');

        $this->sendNotification($order, 'expire')->assertOk();

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee('Pesanan dibatalkan karena tidak dibayar');
    }

    public function test_late_pending_notification_does_not_undo_a_payment(): void
    {
        $order = Order::factory()->for($this->player)->create();
        $this->fakeStatusApi($order, 'pending');

        $this->sendNotification($order, 'pending')->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_refund_after_payment_rejects_the_order_and_cancels_the_delivery(): void
    {
        $order = $this->unpaidOrder([
            'fulfillment_mode' => FulfillmentMode::Automatic,
            'delivery_commands' => ['lp user NalaBlu parent set vip'],
        ]);
        Http::fake(["https://api.sandbox.midtrans.com/v2/{$order->code}/status" => Http::sequence()
            ->push($this->gatewayStatus($order, 'settlement'))
            ->push($this->gatewayStatus($order, 'refund'))]);

        $this->sendNotification($order, 'settlement')->assertOk();
        $this->sendNotification($order, 'refund')->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Rejected, $order->status);
        $this->assertSame(DeliveryStatus::Cancelled, $order->delivery->status);
        $this->assertStringContainsString('Pembayaran dibatalkan Midtrans', $order->admin_note);
    }

    public function test_unknown_order_notification_is_acknowledged(): void
    {
        $order = Order::factory()->make(['code' => 'EVT-TESTDASHBRD']);

        $this->sendNotification($order, 'settlement')->assertOk()->assertSee('Ignored');
    }

    public function test_show_page_checks_the_status_and_shows_the_paid_order(): void
    {
        $order = $this->unpaidOrder();
        $this->fakeStatusApi($order, 'settlement');

        $this->actingAsPlayer($this->player)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee('Dibayar · sedang diproses')
            ->assertSee($order->code)
            ->assertDontSee('data-snap-token', false);

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_status_endpoint_reports_a_payment_and_only_to_its_owner(): void
    {
        $order = $this->unpaidOrder();
        $this->fakeStatusApi($order, 'settlement');

        $this->actingAsPlayer(Player::factory()->create())->getJson(route('server.orders.status', ['server' => $order->server, 'order' => $order]))->assertNotFound();

        $this->actingAsPlayer($this->player)->getJson(route('server.orders.status', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertExactJson(['status' => OrderStatus::Pending->value]);
    }

    public function test_sync_command_cancels_overdue_orders_that_were_never_paid(): void
    {
        $abandoned = $this->unpaidOrder(['expires_at' => now()->subMinutes(10)]);
        $paidLate = $this->unpaidOrder(['expires_at' => now()->subMinutes(10)]);
        $fresh = $this->unpaidOrder();

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$abandoned->code}/status" => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404),
            "https://api.sandbox.midtrans.com/v2/{$paidLate->code}/status" => Http::response($this->gatewayStatus($paidLate, 'settlement')),
        ]);

        $this->artisan('pembayaran:sinkron')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $abandoned->refresh()->status);
        $this->assertSame(OrderStatus::Pending, $paidLate->refresh()->status);
        $this->assertSame(OrderStatus::AwaitingPayment, $fresh->refresh()->status);
    }

    private function actingAsPlayer(Player $player): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function unpaidOrder(array $attributes = []): Order
    {
        return Order::factory()->for($this->player)->awaitingPayment()->create(['price' => 50_000, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function gatewayStatus(Order $order, string $transactionStatus, array $overrides = []): array
    {
        return [
            'status_code' => $transactionStatus === 'settlement' ? '200' : '201',
            'transaction_id' => 'trx-'.$order->code,
            'order_id' => $order->code,
            'gross_amount' => number_format($order->price, 2, '.', ''),
            'payment_type' => 'qris',
            'transaction_status' => $transactionStatus,
            'fraud_status' => 'accept',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeStatusApi(Order $order, string $transactionStatus, array $overrides = []): void
    {
        Http::fake(["https://api.sandbox.midtrans.com/v2/{$order->code}/status" => Http::response($this->gatewayStatus($order, $transactionStatus, $overrides))]);
    }

    private function fakeStatusApiNotFound(): void
    {
        Http::fake(['https://api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404)]);
    }

    /**
     * Notifikasi dengan signature yang benar (SHA512 order_id + status_code + gross_amount + server key).
     */
    private function sendNotification(Order $order, string $transactionStatus, ?string $signature = null): TestResponse
    {
        $payload = $this->gatewayStatus($order, $transactionStatus);
        $payload['signature_key'] = $signature ?? hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].self::SERVER_KEY);

        return $this->postJson(route('midtrans.notification'), $payload);
    }
}
