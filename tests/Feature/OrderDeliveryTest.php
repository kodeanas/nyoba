<?php

namespace Tests\Feature;

use App\DeliveryStatus;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PaysOrders;
use Tests\Concerns\SendsWebBridgeRequests;
use Tests\TestCase;

class OrderDeliveryTest extends TestCase
{
    use PaysOrders;
    use RefreshDatabase;
    use SendsWebBridgeRequests;

    private Server $server;

    private ProductCategory $category;

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureWebBridgeSecret();
        $this->server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc']);
        $this->category = ProductCategory::factory()->for($this->server)->create(['slug' => 'rank']);
        $this->player = Player::factory()->create(['name' => 'NalaBlu', 'minecraft_uuid' => 'aaaa-1', 'edition' => 'java']);
    }

    public function test_buying_an_automatic_product_queues_a_delivery_with_final_commands(): void
    {
        $order = $this->placePaidOrder($this->player, $this->product(['delivery_commands' => ['/lp user {player} parent set lunaris', 'eco give {player} 100', '  ']]));

        $delivery = $order->delivery;
        $this->assertSame(DeliveryStatus::Waiting, $delivery->status);
        $this->assertSame(['lp user NalaBlu parent set lunaris', 'eco give NalaBlu 100'], $delivery->commands);
        $this->assertSame('aaaa-1', $delivery->player_uuid);
        $this->assertStringStartsWith('dlv_', $delivery->public_id);
    }

    public function test_custom_products_do_not_create_a_delivery(): void
    {
        $order = $this->placePaidOrder($this->player, Product::factory()->custom()->for($this->category, 'category')->create(['price' => 10_000]));

        $this->assertNull($order->delivery);
    }

    public function test_plugin_pulls_waiting_deliveries_and_online_players_come_first(): void
    {
        $offlineOrder = $this->placePaidOrder($this->player, $this->product());
        $onlinePlayer = Player::factory()->create(['name' => 'Kael_ID']);
        $onlineOrder = $this->placePaidOrder($onlinePlayer, $this->product());

        $response = $this->sendToWebBridge('deliveries/pull', $this->pullPayload(['kael_id']))->assertOk();

        $this->assertSame([$onlineOrder->delivery->public_id, $offlineOrder->delivery->public_id], array_column($response->json('deliveries'), 'id'));
        $response->assertJsonPath('deliveries.0.orderCode', $onlineOrder->code)
            ->assertJsonPath('deliveries.0.player.name', 'Kael_ID')
            ->assertJsonPath('deliveries.0.requiresOnline', false);

        $this->assertSame(DeliveryStatus::Sent, $offlineOrder->delivery->refresh()->status);
        $this->assertSame(1, $offlineOrder->delivery->attempts);

        $this->sendToWebBridge('deliveries/pull', $this->pullPayload())->assertJsonCount(0, 'deliveries');
    }

    public function test_unacknowledged_delivery_is_offered_again_after_two_minutes(): void
    {
        $delivery = OrderDelivery::factory()->sent(secondsAgo: 121)->for(Order::factory()->for($this->server))->create();
        OrderDelivery::factory()->sent(secondsAgo: 30)->for(Order::factory()->for($this->server))->create();

        $this->sendToWebBridge('deliveries/pull', $this->pullPayload())
            ->assertJsonCount(1, 'deliveries')
            ->assertJsonPath('deliveries.0.id', $delivery->public_id);
    }

    public function test_successful_ack_completes_the_order_and_repeating_it_changes_nothing(): void
    {
        $order = $this->placePaidOrder($this->player, $this->product());
        $id = $order->delivery->public_id;

        $this->sendToWebBridge('deliveries/ack', $this->ackPayload([['id' => $id, 'success' => true, 'output' => null]]))
            ->assertOk()->assertJson(['accepted' => 1]);
        $this->sendToWebBridge('deliveries/ack', $this->ackPayload([['id' => $id, 'success' => false, 'output' => 'late duplicate']]))->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame('Dikirim otomatis oleh server.', $order->admin_note);
        $this->assertSame(DeliveryStatus::Delivered, $order->delivery->status);
    }

    public function test_failed_ack_keeps_the_order_pending_and_admin_can_resend(): void
    {
        $order = $this->placePaidOrder($this->player, $this->product());

        $this->sendToWebBridge('deliveries/ack', $this->ackPayload([
            ['id' => $order->delivery->public_id, 'success' => false, 'output' => 'Unknown command: customrod'],
            ['id' => 'dlv_tidak_ada', 'success' => true],
        ]))->assertOk()->assertJson(['accepted' => 1]);

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        $this->assertSame(DeliveryStatus::Failed, $order->delivery->status);

        $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Unknown command: customrod')
            ->assertSee('Kirim ulang');

        $this->post(route('admin.orders.resend-delivery', $order))->assertRedirect(route('admin.orders.show', $order));
        $this->assertSame(DeliveryStatus::Waiting, $order->delivery->refresh()->status);
    }

    public function test_rejecting_or_completing_manually_cancels_the_delivery(): void
    {
        $rejected = $this->placePaidOrder($this->player, $this->product());
        $completed = $this->placePaidOrder($this->player, $this->product());

        $rejected->reject('Salah beli');
        $completed->complete('Diberikan manual');

        $this->assertSame(DeliveryStatus::Cancelled, $rejected->delivery->refresh()->status);
        $this->assertSame(DeliveryStatus::Cancelled, $completed->delivery->refresh()->status);
        $this->sendToWebBridge('deliveries/pull', $this->pullPayload())->assertJsonCount(0, 'deliveries');
    }

    public function test_admin_cannot_process_an_order_while_the_plugin_is_delivering_it(): void
    {
        $order = $this->placePaidOrder($this->player, $this->product());
        $this->sendToWebBridge('deliveries/pull', $this->pullPayload())->assertJsonCount(1, 'deliveries');

        $this->actingAs(User::factory()->create())
            ->post(route('admin.orders.reject', $order), ['reason' => 'Coba tolak'])
            ->assertSessionHas('error');

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_player_sees_that_the_order_waits_for_the_server(): void
    {
        $order = $this->placePaidOrder($this->player, $this->product(['requires_online' => true]));

        $this->withSession(['store_player' => ['name' => 'NalaBlu', 'edition' => 'java', 'uuid' => 'aaaa-1']])
            ->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))
            ->assertOk()
            ->assertSee('Menunggu server')
            ->assertSee('hanya bisa masuk saat kamu sedang online');
    }

    public function test_pull_and_ack_require_a_valid_signature(): void
    {
        $this->postJson('/api/webbridge/deliveries/pull', $this->pullPayload())->assertUnauthorized();
        $this->postJson('/api/webbridge/deliveries/ack', $this->ackPayload([]))->assertUnauthorized();
    }

    public function test_the_statistic_plugin_secret_cannot_be_used_for_deliveries(): void
    {
        $order = $this->placePaidOrder($this->player, $this->product());

        $this->sendToWebBridge('deliveries/ack', $this->ackPayload([['id' => $order->delivery->public_id, 'success' => true]]), $this->webBridgeSecret)
            ->assertUnauthorized();
        $this->sendToWebBridge('status', ['version' => 1, 'type' => 'status', 'timestamp' => time(), 'online' => 0, 'players' => []], $this->webBridgeStoreSecret)
            ->assertUnauthorized();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_deliveries_are_refused_when_the_store_secret_is_not_configured(): void
    {
        config(['services.webbridge.store_secret' => null]);

        $this->sendToWebBridge('deliveries/pull', $this->pullPayload())->assertServiceUnavailable();
    }

    public function test_unpaid_order_is_not_delivered(): void
    {
        $order = Order::place($this->player, $this->product());

        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertNull($order->delivery);
        $this->sendToWebBridge('deliveries/pull', $this->pullPayload())->assertJsonCount(0, 'deliveries');
    }

    private function placePaidOrder(Player $player, Product $product): Order
    {
        return $this->payOrder(Order::place($player, $product));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes = []): Product
    {
        return Product::factory()->for($this->category, 'category')->create([
            'price' => 20_000,
            'delivery_commands' => ['lp user {player} parent set lunaris'],
            ...$attributes,
        ]);
    }

    /**
     * @param  list<string>  $online
     * @return array<string, mixed>
     */
    private function pullPayload(array $online = []): array
    {
        return ['version' => 1, 'type' => 'deliveries.pull', 'timestamp' => time(), 'online' => $online];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @return array<string, mixed>
     */
    private function ackPayload(array $results): array
    {
        return ['version' => 1, 'type' => 'deliveries.ack', 'timestamp' => time(), 'results' => $results];
    }
}
