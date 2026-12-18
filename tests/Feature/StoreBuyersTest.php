<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\OrderStatus;
use App\Services\MidtransSnap;
use App\Services\StoreBuyers;
use Database\Seeders\ServerSeeder;
use Database\Seeders\StoreCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreBuyersTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ServerSeeder::class, StoreCatalogSeeder::class]);
        $this->travelTo('2026-12-18 12:00:00');
        $this->server = Server::query()->where('slug', 'evertalemc')->sole();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function buy(Player $player, int $price, array $attributes = []): Order
    {
        return Order::factory()->for($this->server)->for($player)->completed()->create(['price' => $price, ...$attributes]);
    }

    private function player(string $name): Player
    {
        return Player::factory()->create(['name' => $name]);
    }

    public function test_top_customer_has_the_highest_total_of_this_month(): void
    {
        $panda = $this->player('Panda');
        $steve = $this->player('Steve');
        $this->buy($panda, 60_000);
        $this->buy($panda, 60_000);
        $this->buy($steve, 100_000);
        $this->buy($steve, 900_000, ['paid_at' => now()->subMonth()]);

        $this->assertTrue($panda->is(app(StoreBuyers::class)->topCustomer($this->server)));
    }

    public function test_latest_buyers_are_unique_newest_first_and_limited(): void
    {
        $panda = $this->player('Panda');
        $this->buy($panda, 10_000, ['paid_at' => now()->subDays(40)]);

        foreach (range(1, StoreBuyers::LATEST_LIMIT) as $number) {
            $this->buy($this->player("Pembeli{$number}"), 10_000, ['paid_at' => now()->subDays(30 - $number)]);
        }

        $this->buy($panda, 10_000);

        $names = app(StoreBuyers::class)->latest($this->server)->pluck('name');

        $this->assertCount(StoreBuyers::LATEST_LIMIT, $names);
        $this->assertSame(['Panda', 'Pembeli10', 'Pembeli9'], $names->take(3)->all());
        $this->assertNotContains('Pembeli1', $names);
    }

    public function test_orders_that_are_not_real_purchases_are_ignored(): void
    {
        $player = $this->player('Panda');
        $this->buy($player, 10_000, ['status' => OrderStatus::AwaitingPayment, 'paid_at' => null]);
        $this->buy($player, 10_000, ['status' => OrderStatus::Cancelled, 'paid_at' => null]);
        $this->buy($player, 10_000, ['status' => OrderStatus::Rejected]);
        $this->buy($player, 0, ['gateway' => null, 'gateway_mode' => null]);
        $this->buy($player, 10_000, ['server_id' => Server::factory()->create()->id]);

        $this->assertNull(app(StoreBuyers::class)->topCustomer($this->server));
        $this->assertCount(0, app(StoreBuyers::class)->latest($this->server));
    }

    public function test_sandbox_purchases_disappear_once_payments_are_in_production(): void
    {
        $this->buy($this->player('Panda'), 10_000);
        $this->assertCount(1, app(StoreBuyers::class)->latest($this->server));

        config(['services.midtrans.is_production' => true]);
        $this->app->forgetInstance(MidtransSnap::class);

        $this->assertCount(0, app(StoreBuyers::class)->latest($this->server));
    }

    public function test_home_and_store_show_real_buyers(): void
    {
        $this->buy($this->player('PandaSultan'), 10_000);

        $this->get(route('evertalemc.home'))->assertOk()->assertSeeInOrder(['Top Customer', 'PandaSultan', 'Pembelian Terbaru', 'PandaSultan']);
        $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'Steve', 'edition' => 'java']])
            ->get(route('evertalemc.store'))
            ->assertOk()
            ->assertSeeInOrder(['Top Customer', 'PandaSultan', 'Pembelian Terbaru', 'PandaSultan']);
    }

    public function test_home_explains_when_there_are_no_purchases(): void
    {
        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSee('Belum ada pembelian bulan ini.')
            ->assertSee('Belum ada pembelian.');
    }
}
