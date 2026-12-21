<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\OrderStatus;
use App\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SalesDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    private Server $skyblock;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-20 15:00:00');

        $this->actingAs(User::factory()->create());
        $this->evertale = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc']);
        $this->skyblock = Server::factory()->create(['name' => 'Skyblock', 'slug' => 'skyblock']);

        Setting::put(Setting::PAYMENT_GATEWAY, PaymentGateway::Tripay->value);
    }

    /**
     * Pesanan lunas lewat Tripay Sandbox (mode yang aktif di test).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function sale(array $attributes = []): Order
    {
        return Order::factory()->create([
            'server_id' => $this->evertale->id,
            'gateway' => PaymentGateway::Tripay,
            'gateway_mode' => 'sandbox',
            'status' => OrderStatus::Completed,
            'paid_at' => now(),
            ...$attributes,
        ]);
    }

    public function test_summary_uses_real_tripay_fees_and_estimates_missing_ones(): void
    {
        $this->sale(['price' => 50_000, 'gateway_fee' => 1_200]);
        $this->sale(['price' => 100_000, 'gateway_fee' => null]);

        $response = $this->get(route('admin.dashboard'))->assertOk();

        $summary = $response->viewData('report')['summary'];
        $this->assertSame(150_000, $summary['gross']);
        $this->assertSame(1_200 + 1_450, $summary['fees']);
        $this->assertSame(1_450, $summary['estimated_fees']);
        $this->assertSame(150_000 - 2_650, $summary['net']);
        $this->assertSame(2, $summary['transactions']);
        $this->assertSame(75_000, $summary['average']);

        $response->assertSee('Rp150.000')->assertSee('Rp147.350')->assertSee('Termasuk estimasi Rp1.450');
    }

    public function test_fee_estimate_follows_global_setting(): void
    {
        Setting::put(Setting::PAYMENT_FEE_FLAT, '1000');
        Setting::put(Setting::PAYMENT_FEE_PERCENT, '1.5');
        $this->sale(['price' => 10_000, 'gateway_fee' => null]);

        $summary = $this->get(route('admin.dashboard'))->viewData('report')['summary'];

        $this->assertSame(1_150, $summary['fees']);
    }

    public function test_rejected_orders_are_refunds_but_their_fee_still_counts(): void
    {
        $this->sale(['price' => 50_000, 'gateway_fee' => 1_100]);
        $this->sale(['price' => 20_000, 'gateway_fee' => 890, 'status' => OrderStatus::Rejected]);

        $summary = $this->get(route('admin.dashboard'))->viewData('report')['summary'];

        $this->assertSame(50_000, $summary['gross']);
        $this->assertSame(1_990, $summary['fees']);
        $this->assertSame([1, 20_000], [$summary['refunded_count'], $summary['refunded_amount']]);
    }

    public function test_unpaid_old_and_other_mode_orders_are_excluded(): void
    {
        $this->sale(['price' => 50_000, 'gateway_fee' => 1_100]);
        $this->sale(['price' => 70_000, 'gateway_mode' => 'production']);
        $this->sale(['price' => 30_000, 'paid_at' => now()->subDays(40)]);
        Order::factory()->for($this->evertale)->awaitingPayment()->create(['gateway_mode' => 'sandbox', 'price' => 90_000]);

        $summary = $this->get(route('admin.dashboard'))->viewData('report')['summary'];

        $this->assertSame([50_000, 1], [$summary['gross'], $summary['transactions']]);
    }

    public function test_period_comparison_and_daily_series(): void
    {
        $this->sale(['price' => 40_000, 'gateway_fee' => 1_030, 'paid_at' => now()->subDays(8)]);
        $this->sale(['price' => 60_000, 'gateway_fee' => 1_170, 'paid_at' => now()->subDay()]);
        $this->sale(['price' => 20_000, 'gateway_fee' => 890]);

        $report = $this->get(route('admin.dashboard', ['periode' => '7-hari']))->assertOk()->viewData('report');

        $this->assertSame(80_000, $report['summary']['gross']);
        $this->assertSame(40_000, $report['previous']['gross']);
        $this->assertSame('day', $report['series']['granularity']);
        $this->assertCount(7, $report['series']['points']);
        $this->assertSame([60_000, 20_000], array_column(array_slice($report['series']['points'], -2), 'gross'));
    }

    public function test_long_custom_range_is_grouped_per_month(): void
    {
        $this->sale(['price' => 25_000, 'paid_at' => '2026-03-10 10:00:00']);

        $report = $this->get(route('admin.dashboard', ['dari' => '2026-01-01', 'sampai' => '2026-12-20']))->assertOk()->viewData('report');

        $this->assertSame('month', $report['series']['granularity']);
        $this->assertCount(12, $report['series']['points']);
        $this->assertSame(25_000, $report['series']['points'][2]['gross']);
    }

    public function test_top_lists_rank_by_revenue(): void
    {
        $sultan = Player::factory()->create(['name' => 'PandaSultan']);
        $panda = Player::factory()->create(['name' => 'PandaKecil']);
        $this->sale(['player_id' => $sultan->id, 'product_name' => 'Rank Legend', 'category_name' => 'Rank', 'price' => 150_000]);
        $this->sale(['player_id' => $panda->id, 'product_name' => 'Custom Tag', 'category_name' => 'Tags', 'price' => 20_000]);
        $this->sale(['player_id' => $panda->id, 'product_name' => 'Custom Tag', 'category_name' => 'Tags', 'price' => 20_000]);

        $report = $this->get(route('admin.dashboard'))->viewData('report');

        $this->assertSame(['Rank Legend', 'Custom Tag'], array_column($report['products'], 'name'));
        $this->assertSame([1, 2], array_column($report['products'], 'quantity'));
        $this->assertSame(['Rank', 'Tags'], array_column($report['categories'], 'name'));
        $this->assertSame(['PandaSultan', 'PandaKecil'], array_column($report['buyers'], 'name'));
    }

    public function test_server_filter_and_per_server_breakdown(): void
    {
        $this->sale(['price' => 50_000, 'gateway_fee' => 1_100]);
        $this->sale(['server_id' => $this->skyblock->id, 'price' => 30_000, 'gateway_fee' => 960]);

        $all = $this->get(route('admin.dashboard'))->viewData('report');
        $this->assertSame(['EvertaleMC', 'Skyblock'], array_column($all['servers'], 'name'));

        $skyblockOnly = $this->get(route('admin.dashboard', ['server' => 'skyblock']))->viewData('report');
        $this->assertSame(30_000, $skyblockOnly['summary']['gross']);
        $this->assertSame([], $skyblockOnly['servers']);
    }

    public function test_conversion_counts_orders_created_in_the_period(): void
    {
        $this->sale(['price' => 50_000]);
        $this->sale(['price' => 50_000]);
        $this->sale(['price' => 50_000, 'status' => OrderStatus::Cancelled, 'paid_at' => null]);
        Order::factory()->for($this->evertale)->awaitingPayment()->create(['gateway_mode' => 'sandbox']);

        $conversion = $this->get(route('admin.dashboard'))->viewData('report')['conversion'];

        $this->assertSame(['created' => 4, 'paid' => 2, 'cancelled' => 1, 'awaiting' => 1, 'rate' => 66.7], $conversion);
    }

    public function test_empty_period_renders_without_errors(): void
    {
        $this->get(route('admin.dashboard', ['periode' => 'hari-ini']))
            ->assertOk()
            ->assertSee('Belum ada penjualan di periode ini.');
    }

    public function test_invalid_filters_return_to_the_default_dashboard(): void
    {
        $this->get(route('admin.dashboard', ['dari' => '2026-12-10', 'sampai' => '2026-12-01']))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors('sampai');

        $this->get(route('admin.dashboard', ['server' => 'tidak-ada']))->assertSessionHasErrors('server');
    }

    public function test_guests_cannot_see_the_dashboard(): void
    {
        auth()->logout();

        $this->get(route('admin.dashboard'))->assertRedirect();
    }

    public function test_admin_updates_the_fee_estimate(): void
    {
        $this->put(route('admin.settings.update'), ['tab' => 'pembayaran', 'payment_fee_flat' => '800', 'payment_fee_percent' => '0,75'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['800', '0.75'], [Setting::get(Setting::PAYMENT_FEE_FLAT), Setting::get(Setting::PAYMENT_FEE_PERCENT)]);
    }
}
