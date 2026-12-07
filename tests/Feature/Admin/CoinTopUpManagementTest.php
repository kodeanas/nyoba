<?php

namespace Tests\Feature\Admin;

use App\CustomCoinTopUp;
use App\Models\CoinPackage;
use App\Models\CoinTopUp;
use App\Models\Player;
use App\Models\User;
use App\TopUpStatus;
use Database\Seeders\CoinPackageSeeder;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CoinTopUpManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        config([
            'services.midtrans.server_key' => 'SB-Mid-server-TEST',
            'services.midtrans.client_key' => 'SB-Mid-client-TEST',
            'services.midtrans.signature_key' => null,
            'services.midtrans.is_production' => false,
        ]);
        Http::preventStrayRequests();
        $this->seed(ServerSeeder::class);
    }

    public function test_admin_can_create_a_package_with_a_formatted_price(): void
    {
        $this->post(route('admin.coin-packages.store'), [
            'name' => 'Peti Coin', 'coin_amount' => '500', 'price' => '50.000', 'badge' => 'Terlaris', 'sort_order' => 1, 'is_active' => '1',
        ])->assertRedirect(route('admin.coin-packages.index'));

        $package = CoinPackage::query()->sole();
        $this->assertSame([500, 50_000, true], [$package->coin_amount, $package->price, $package->is_active]);

        $this->get(route('admin.coin-packages.index'))->assertOk()->assertSee('Peti Coin')->assertSee('Rp50.000')->assertSee('Rp100/Coin');
    }

    public function test_admin_sets_custom_top_up_limits_in_rupiah(): void
    {
        $this->get(route('admin.coin-packages.index'))->assertOk()->assertSee('Top up jumlah custom')->assertSee('min. 5 Coin');

        $this->put(route('admin.coin-packages.custom'), ['enabled' => '1', 'min_price' => '5.000', 'max_price' => 'Rp 500.000'])
            ->assertRedirect(route('admin.coin-packages.index'));

        $customTopUp = CustomCoinTopUp::current();
        $this->assertSame([true, 5_000, 500_000, 5, 500], [$customTopUp->isEnabled, $customTopUp->minPrice, $customTopUp->maxPrice, $customTopUp->minCoins(), $customTopUp->maxCoins()]);

        $this->put(route('admin.coin-packages.custom'), ['min_price' => '', 'max_price' => '']);
        $customTopUp = CustomCoinTopUp::current();
        $this->assertSame([false, 5_000, 10_000_000], [$customTopUp->isEnabled, $customTopUp->minPrice, $customTopUp->maxPrice]);
    }

    public function test_custom_top_up_limits_are_validated(): void
    {
        $this->put(route('admin.coin-packages.custom'), ['enabled' => '1', 'max_price' => '20.000.000'])->assertSessionHasErrors('max_price');
        $this->put(route('admin.coin-packages.custom'), ['enabled' => '1', 'min_price' => '500'])->assertSessionHasErrors('min_price');
        $this->put(route('admin.coin-packages.custom'), ['enabled' => '1', 'min_price' => '100.000', 'max_price' => '50.000'])->assertSessionHasErrors('max_price');
    }

    public function test_package_price_must_respect_qris_limits(): void
    {
        $this->post(route('admin.coin-packages.store'), ['name' => 'Murah', 'coin_amount' => 1, 'price' => 500, 'sort_order' => 1])
            ->assertSessionHasErrors('price');
    }

    public function test_changing_a_package_price_does_not_change_existing_top_ups(): void
    {
        $package = CoinPackage::factory()->create(['coin_amount' => 500, 'price' => 50_000]);
        $topUp = CoinTopUp::factory()->create(['coin_package_id' => $package->id, 'price' => 50_000]);

        $this->put(route('admin.coin-packages.update', $package), [
            'name' => $package->name, 'coin_amount' => 500, 'price' => 60_000, 'sort_order' => 1, 'is_active' => '1',
        ])->assertRedirect();

        $this->assertSame(60_000, $package->refresh()->price);
        $this->assertSame(50_000, $topUp->refresh()->price);
    }

    public function test_deleting_a_package_keeps_its_top_up_history(): void
    {
        $package = CoinPackage::factory()->create();
        $topUp = CoinTopUp::factory()->paid()->create(['coin_package_id' => $package->id]);

        $this->delete(route('admin.coin-packages.destroy', $package))->assertRedirect();

        $this->assertModelMissing($package);
        $this->assertNull($topUp->refresh()->coin_package_id);
    }

    public function test_top_up_index_shows_paid_top_ups_revenue_and_notification_url(): void
    {
        $paid = CoinTopUp::factory()->paid()->create(['price' => 25_000]);
        $pending = CoinTopUp::factory()->create();

        $this->get(route('admin.topups.index'))
            ->assertOk()
            ->assertSee($paid->code)
            ->assertDontSee($pending->code)
            ->assertSee('Rp25.000')
            ->assertSee(route('midtrans.notification'))
            ->assertSee('Sandbox');
    }

    public function test_admin_can_force_a_status_check(): void
    {
        $player = Player::factory()->withCoins(0)->create();
        $topUp = CoinTopUp::factory()->for($player)->create(['coin_amount' => 250, 'price' => 25_000]);
        Http::fake(["https://api.sandbox.midtrans.com/v2/{$topUp->code}/status" => Http::response([
            'status_code' => '200', 'order_id' => $topUp->code, 'gross_amount' => '25000.00', 'transaction_status' => 'settlement', 'payment_type' => 'qris',
        ])]);

        $this->post(route('admin.topups.sync', $topUp))->assertRedirect(route('admin.topups.show', $topUp));

        $this->assertSame(TopUpStatus::Paid, $topUp->refresh()->status);
        $this->assertSame(250, $player->refresh()->coin_balance);
        $this->get(route('admin.topups.show', $topUp))->assertOk()->assertSee('settlement')->assertSee('+250');
    }

    public function test_package_seeder_only_runs_on_an_empty_table(): void
    {
        $this->seed(CoinPackageSeeder::class);
        CoinPackage::query()->first()->update(['price' => 12_345]);

        $this->seed(CoinPackageSeeder::class);

        $this->assertSame(4, CoinPackage::query()->count());
        $this->assertTrue(CoinPackage::query()->where('price', 12_345)->exists());
    }
}
