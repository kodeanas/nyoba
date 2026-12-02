<?php

namespace Tests\Feature\Admin;

use App\CoinTransactionType;
use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\Models\User;
use App\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    private Server $jackals;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->evertale = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
        $this->jackals = Server::factory()->comingSoon()->create(['name' => 'JackalsID', 'slug' => 'jackalsid', 'sort_order' => 2]);
    }

    public function test_index_shows_pending_orders_of_the_current_server_by_default(): void
    {
        $pending = Order::factory()->for($this->evertale)->create();
        $completed = Order::factory()->for($this->evertale)->completed()->create();
        $otherServer = Order::factory()->for($this->jackals)->create();

        $this->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($pending->code)
            ->assertDontSee($completed->code)
            ->assertDontSee($otherServer->code);
    }

    public function test_orders_can_be_searched_by_code(): void
    {
        $wanted = Order::factory()->for($this->evertale)->create(['code' => 'EVT-ABC234']);
        $other = Order::factory()->for($this->evertale)->create(['code' => 'EVT-XYZ789']);

        $this->get(route('admin.orders.index', ['cari' => 'abc234']))
            ->assertOk()
            ->assertSee($wanted->code)
            ->assertDontSee($other->code);
    }

    public function test_admin_can_complete_a_pending_order(): void
    {
        $order = Order::factory()->for($this->evertale)->create();

        $this->post(route('admin.orders.complete', $order))->assertRedirect(route('admin.orders.show', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertNotNull($order->processed_at);
    }

    public function test_rejecting_an_order_refunds_the_coins(): void
    {
        $player = Player::factory()->withCoins(10)->create();
        $order = Order::factory()->for($this->evertale)->for($player)->create(['price_coins' => 50]);

        $this->post(route('admin.orders.reject', $order), ['reason' => 'Nama tag tidak sesuai aturan.'])
            ->assertRedirect(route('admin.orders.show', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Rejected, $order->status);
        $this->assertSame('Nama tag tidak sesuai aturan.', $order->admin_note);
        $this->assertSame(60, $player->refresh()->coin_balance);
        $transaction = $player->coinTransactions()->sole();
        $this->assertSame([50, 60, CoinTransactionType::OrderRefund], [$transaction->amount, $transaction->balance_after, $transaction->type]);
    }

    public function test_rejecting_requires_a_reason(): void
    {
        $order = Order::factory()->for($this->evertale)->create();

        $this->post(route('admin.orders.reject', $order), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_a_processed_order_cannot_be_processed_again(): void
    {
        $player = Player::factory()->withCoins(10)->create();
        $order = Order::factory()->for($this->evertale)->for($player)->completed()->create();

        $this->post(route('admin.orders.reject', $order), ['reason' => 'Coba refund dobel.'])->assertSessionHas('error');

        $this->assertSame(OrderStatus::Completed, $order->refresh()->status);
        $this->assertSame(10, $player->refresh()->coin_balance);
    }

    public function test_order_of_another_server_is_not_found(): void
    {
        $order = Order::factory()->for($this->jackals)->create();

        $this->get(route('admin.orders.show', $order))->assertNotFound();
        $this->post(route('admin.orders.complete', $order))->assertNotFound();
    }

    public function test_detail_page_shows_custom_inputs_and_actions(): void
    {
        $order = Order::factory()->for($this->evertale)->create([
            'custom_inputs' => [['label' => 'Warna', 'type' => 'color', 'value' => '#ff0000']],
        ]);

        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('#ff0000')
            ->assertSee('Tandai selesai')
            ->assertSee('Tolak & kembalikan Coin', false);
    }
}
