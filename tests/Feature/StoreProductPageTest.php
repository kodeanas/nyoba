<?php

namespace Tests\Feature;

use App\DiscountType;
use App\Http\Controllers\StoreAccessController;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use Database\Seeders\ServerSeeder;
use Database\Seeders\StoreCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StoreProductPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ServerSeeder::class, StoreCatalogSeeder::class]);
        Player::factory()->withCoins(120)->create(['name' => 'NalaBlu', 'edition' => 'bedrock']);
    }

    private function visitAsPlayer(string $categorySlug, string $productSlug): TestResponse
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'NalaBlu', 'edition' => 'bedrock']])
            ->get(route('evertalemc.store.product', [$categorySlug, $productSlug]));
    }

    public function test_rank_detail_shows_benefits_price_breakdown_and_recipient(): void
    {
        $response = $this->visitAsPlayer('rank', 'lunaris');

        $response->assertOk();
        $response->assertSee('<title>Lunaris — Store EvertaleMC</title>', false);
        $response->assertSeeInOrder(['Store', 'Rank', 'Lunaris']);
        $response->assertSeeInOrder(['Semua benefit Crescent', '6 /sethome', '/fly di lobby']);
        $response->assertSeeInOrder(['Harga normal', '200 Coin', '-25%', '150', 'Hemat 50 Coin']);
        $response->assertSee('Rank ke-3 dari 7');
        $response->assertSee('Permanen');
        $response->assertSee('images/ranks/lunaris-prefix.png', false);
        $response->assertSee('NalaBlu');
        $response->assertSee('Bedrock Edition');
    }

    public function test_benefits_support_bold_italic_and_strike_but_not_raw_html(): void
    {
        Product::query()->where('slug', 'lunaris')->sole()->update(['benefits' => [
            '**6** /sethome', '*Kit* harian', '~~Lama~~ baru', '<script>alert(1)</script>Aman',
        ]]);

        $this->visitAsPlayer('rank', 'lunaris')
            ->assertOk()
            ->assertSee('<strong>6</strong> /sethome', false)
            ->assertSee('<em>Kit</em> harian', false)
            ->assertSee('<del>Lama</del> baru', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Aman');
    }

    public function test_player_with_enough_coins_sees_the_buy_button(): void
    {
        $this->visitAsPlayer('rank', 'crescent')
            ->assertSee('Beli sekarang')
            ->assertDontSee('Saldo kurang');
    }

    public function test_player_without_enough_coins_is_asked_to_top_up(): void
    {
        $missingCoins = 150 - 120;

        $this->visitAsPlayer('rank', 'lunaris')
            ->assertSee("Saldo kurang {$missingCoins} Coin")
            ->assertSee('Top Up Coin')
            ->assertDontSee('Beli sekarang');
    }

    public function test_item_detail_shows_rarity_and_enchantments(): void
    {
        $this->visitAsPlayer('fishing-rod', 'joran-leviathan')
            ->assertOk()
            ->assertSee('Legendary')
            ->assertSeeInOrder(['Enchant', 'Lure III', 'Luck of the Sea III', 'Mending']);
    }

    public function test_tag_detail_previews_the_tag_with_the_player_name(): void
    {
        $this->visitAsPlayer('tags', 'legend')
            ->assertOk()
            ->assertSee('[Legend]')
            ->assertSeeInOrder(['Preview chat', '[Legend]', 'NalaBlu']);
    }

    public function test_suffix_tag_is_previewed_after_the_player_name(): void
    {
        $tag = Product::query()->where('slug', 'legend')->sole();
        $tag->update(['type_attributes' => [...$tag->type_attributes, 'tag_position' => 'suffix']]);

        $this->visitAsPlayer('tags', 'legend')
            ->assertOk()
            ->assertSeeInOrder(['Preview chat', 'NalaBlu', '[Legend]', 'halo semua!']);
    }

    public function test_detail_lists_other_products_of_the_same_category(): void
    {
        $response = $this->visitAsPlayer('rank', 'noctis');

        $response->assertSee('Rank lainnya');
        $response->assertSee(route('evertalemc.store.product', ['rank', 'crescent']), false);
        $response->assertDontSee(route('evertalemc.store.product', ['rank', 'eclipsion']), false);
        $response->assertDontSee(route('evertalemc.store.product', ['tags', 'legend']), false);
    }

    public function test_store_cards_link_to_the_detail_page(): void
    {
        $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'NalaBlu', 'edition' => 'java']])
            ->get(route('evertalemc.store.category', 'rank'))
            ->assertSee('href="'.route('evertalemc.store.product', ['rank', 'lunaris']).'"', false);
    }

    public function test_visitor_without_a_nickname_is_sent_to_the_form_and_returned_afterwards(): void
    {
        $productUrl = route('evertalemc.store.product', ['rank', 'lunaris']);

        $this->get($productUrl)->assertRedirect(route('evertalemc.store'));

        $this->post(route('evertalemc.store.access'), ['edition' => 'java', 'nickname' => 'NalaBlu'])
            ->assertRedirect($productUrl);
    }

    public function test_hidden_or_unknown_products_return_not_found(): void
    {
        Product::query()->where('slug', 'selene')->update(['is_active' => false]);
        ProductCategory::query()->where('slug', 'tags')->update(['is_active' => false]);

        $this->visitAsPlayer('rank', 'selene')->assertNotFound();
        $this->visitAsPlayer('tags', 'legend')->assertNotFound();
        $this->visitAsPlayer('rank', 'tidak-ada')->assertNotFound();
        $this->visitAsPlayer('tags', 'lunaris')->assertNotFound();
    }

    public function test_fixed_discount_and_duration_are_shown(): void
    {
        Product::query()->where('slug', 'legend')->update([
            'price_coins' => 20,
            'discount_type' => DiscountType::Fixed,
            'discount_value' => 5,
            'duration_days' => 30,
        ]);

        $this->visitAsPlayer('tags', 'legend')
            ->assertSee('-5 Coin')
            ->assertSee('Hemat 5 Coin')
            ->assertSee('Berlaku 30 hari');
    }
}
