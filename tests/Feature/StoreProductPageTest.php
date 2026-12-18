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
        Player::factory()->create(['name' => 'NalaBlu', 'edition' => 'bedrock']);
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
        $response->assertSeeInOrder(['Harga normal', 'Rp200.000', '-25%', 'Rp150.000', 'Hemat Rp50.000']);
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

    public function test_buy_button_shows_the_price_paid_with_qris(): void
    {
        $this->visitAsPlayer('rank', 'lunaris')
            ->assertSee('Beli · Rp150.000')
            ->assertSee('Bayar pakai QRIS')
            ->assertDontSee('Top Up');
    }

    public function test_item_detail_shows_rarity_and_enchantments(): void
    {
        $this->visitAsPlayer('fishing-rod', 'joran-leviathan')
            ->assertOk()
            ->assertSee('Legendary')
            ->assertSeeInOrder(['Enchant', 'Lure III', 'Luck of the Sea III', 'Mending']);
    }

    public function test_list_shows_only_the_first_image_and_the_detail_page_shows_all(): void
    {
        Product::query()->where('slug', 'joran-leviathan')->sole()->update(['images' => ['products/utama.png', 'products/kedua.png']]);

        $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'NalaBlu', 'edition' => 'java']])
            ->get(route('evertalemc.store.category', 'fishing-rod'))
            ->assertSee('storage/products/utama.png', false)
            ->assertDontSee('storage/products/kedua.png', false);

        $this->visitAsPlayer('fishing-rod', 'joran-leviathan')
            ->assertSeeInOrder(['storage/products/utama.png', 'storage/products/kedua.png'], false)
            ->assertSee('Gambar berikutnya');
    }

    public function test_rank_keeps_its_icon_in_front_of_the_extra_images(): void
    {
        $product = Product::query()->where('slug', 'lunaris')->sole();
        $product->update(['images' => ['products/kit.png']]);

        $this->assertStringContainsString('images/ranks/', (string) $product->coverImageUrl());
        $this->visitAsPlayer('rank', 'lunaris')
            ->assertSeeInOrder(['Ikon Lunaris', 'storage/products/kit.png'], false);
    }

    public function test_tag_detail_previews_the_tag_with_the_player_name(): void
    {
        $this->visitAsPlayer('tags', 'legend')
            ->assertOk()
            ->assertSee('[Legend]')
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
            'price' => 20_000,
            'discount_type' => DiscountType::Fixed,
            'discount_value' => 5_000,
            'duration_days' => 30,
        ]);

        $this->visitAsPlayer('tags', 'legend')
            ->assertSee('-Rp5.000')
            ->assertSee('Hemat Rp5.000')
            ->assertSee('Berlaku 30 hari');
    }
}
