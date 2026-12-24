<?php

namespace Tests\Feature\Admin;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\ProductDisplayType;
use App\Services\RankUpgrade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RankUpgradePreviewTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    private ProductCategory $rankCategory;

    private Product $crescent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->server = Server::factory()->create(['slug' => 'evertalemc', 'sort_order' => 1]);
        $this->rankCategory = ProductCategory::factory()->for($this->server)->ofType(ProductDisplayType::Rank)
            ->withDurationOptions([30, null])
            ->create(['upgrade_enabled' => true]);

        $this->rank('Noctis', 1, 23_000);
        $this->crescent = $this->rank('Crescent', 2, 56_000);
        $this->rank('Eclipse', 3, 100_000);
        app(RankUpgrade::class)->markSynced($this->server);
    }

    public function test_unsaved_prices_are_projected_to_and_from_the_rank(): void
    {
        $this->preview(['duration_prices' => ['permanen' => ['price' => '56000', 'discount_type' => 'percent', 'discount_value' => '50']]])
            ->assertOk()
            ->assertSeeInOrder([
                'Naik ke Crescent', 'Noctis', 'Rp16.500', 'Turun Rp16.500 dari harga sekarang (Rp33.000)',
                'Naik dari Crescent', 'Eclipse', 'Rp44.000',
            ]);

        $this->assertNull($this->crescent->fresh()->duration_prices['permanen']['discount_type']);
    }

    public function test_a_higher_price_makes_the_next_upgrade_cheaper(): void
    {
        $this->preview(['duration_prices' => ['permanen' => ['price' => '80000']]])
            ->assertOk()
            ->assertSeeInOrder(['Rp57.000', 'Naik Rp24.000', 'Eclipse', 'Rp20.000', 'Turun Rp24.000']);
    }

    public function test_upgrades_at_the_minimum_price_are_flagged(): void
    {
        $this->preview(['duration_prices' => ['permanen' => ['price' => '150000']]])
            ->assertOk()
            ->assertSee('Pemain hanya bayar harga minimal');
    }

    public function test_new_ranks_have_no_saved_price_to_compare(): void
    {
        $this->preview(['product_id' => '', 'name' => 'Lunaris', 'type_attributes' => ['tier' => '4'], 'duration_prices' => ['permanen' => ['price' => '150000']]])
            ->assertOk()
            ->assertSeeInOrder(['Naik ke Lunaris', 'Noctis', 'Rp127.000', 'Crescent', 'Rp94.000', 'Eclipse', 'Rp50.000'])
            ->assertDontSee('dari harga sekarang');
    }

    public function test_missing_permanent_price_and_disabled_upgrade(): void
    {
        $this->preview(['duration_prices' => ['30' => ['price' => '20000'], 'permanen' => ['price' => '']]])
            ->assertOk()->assertSee('Isi harga Permanen dulu');

        $this->rankCategory->update(['upgrade_enabled' => false]);

        $this->assertSame('', trim($this->preview()->assertOk()->getContent()));
    }

    public function test_only_admins_can_preview_categories_of_the_current_server(): void
    {
        $otherCategory = ProductCategory::factory()->for(Server::factory()->create(['sort_order' => 2]))->ofType(ProductDisplayType::Rank)->create();
        $this->preview(['product_category_id' => $otherCategory->id])->assertNotFound();
        $this->preview(['duration_prices' => ['permanen' => ['price' => 'abc']]])->assertUnprocessable();

        auth()->logout();
        $this->preview()->assertUnauthorized();
    }

    public function test_product_form_contains_the_preview_panel(): void
    {
        $this->get(route('admin.products.edit', $this->crescent))
            ->assertOk()
            ->assertSee('data-upgrade-preview="'.route('admin.products.upgrade-preview').'"', false);
    }

    private function rank(string $name, int $tier, int $permanentPrice): Product
    {
        return Product::factory()->for($this->rankCategory, 'category')->withDurationPrices(['30' => 10_000, 'permanen' => $permanentPrice])->create([
            'name' => $name,
            'slug' => strtolower($name),
            'type_attributes' => ['tier' => $tier, 'color' => '#ffffff', 'luckperms_group' => strtolower($name), 'equivalent_groups' => []],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function preview(array $overrides = []): TestResponse
    {
        return $this->postJson(route('admin.products.upgrade-preview'), [
            'product_id' => $this->crescent->id,
            'product_category_id' => $this->rankCategory->id,
            'name' => 'Crescent',
            'fulfillment_mode' => 'automatic',
            'type_attributes' => ['tier' => '2'],
            'duration_prices' => ['permanen' => ['price' => '56000']],
            ...$overrides,
        ]);
    }
}
