<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Player;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResetOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_every_order_and_delivery_after_confirmation(): void
    {
        $orders = Order::factory()->count(2)->create();
        OrderDelivery::query()->create([
            'public_id' => 'dlv_test', 'order_id' => $orders[0]->id, 'player_name' => 'Panda',
            'commands' => ['say hai'], 'status' => 'waiting',
        ]);
        $product = Product::factory()->create();

        $this->artisan('pesanan:reset')
            ->expectsQuestion('Ketik HAPUS untuk menghapus 2 pesanan', 'HAPUS')
            ->expectsOutputToContain('2 pesanan dan 1 pengiriman dihapus.')
            ->assertSuccessful();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_deliveries', 0);
        $this->assertSame(2, Player::query()->count());
        $this->assertModelExists($product);
    }

    public function test_wrong_confirmation_deletes_nothing(): void
    {
        Order::factory()->create();

        $this->artisan('pesanan:reset')
            ->expectsQuestion('Ketik HAPUS untuk menghapus 1 pesanan', 'hapus')
            ->assertFailed();

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_sandbox_option_keeps_production_orders(): void
    {
        Order::factory()->create(['gateway_mode' => 'sandbox']);
        $production = Order::factory()->create(['gateway_mode' => 'production']);

        $this->artisan('pesanan:reset', ['--sandbox' => true, '--force' => true])->assertSuccessful();

        $this->assertSame([$production->id], Order::query()->pluck('id')->all());
    }
}
