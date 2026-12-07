<?php

namespace Tests\Feature;

use App\DiscountType;
use App\Http\Controllers\StoreAccessController;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PromoBanner;
use App\Models\Server;
use Database\Seeders\PromoBannerSeeder;
use Database\Seeders\RuleSectionSeeder;
use Database\Seeders\ServerSeeder;
use Database\Seeders\StoreCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ServerSeeder::class, StoreCatalogSeeder::class]);
    }

    private function visitStoreAsPlayer(string $url): TestResponse
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'Steve', 'edition' => 'java']])->get($url);
    }

    private function category(string $slug): ProductCategory
    {
        return ProductCategory::query()->where('slug', $slug)->firstOrFail();
    }

    public function test_rules_page_renders_with_its_menu_marked_active(): void
    {
        $this->seed(RuleSectionSeeder::class);

        $this->get(route('evertalemc.rules'))
            ->assertOk()
            ->assertSeeInOrder(['Umum', 'Chat', 'Gameplay & PvP', 'Sanksi berulang', 'Mod yang boleh &amp; tidak', 'Lapor &amp; banding'], false)
            ->assertSee('href="'.route('evertalemc.rules').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_evertalemc_home_page_shows_featured_ranks_from_the_catalog(): void
    {
        $response = $this->get(route('evertalemc.home'));

        $response->assertOk();
        $response->assertSee('Rank Populer');
        $response->assertSee('href="'.route('evertalemc.store.category', 'rank').'"', false);
        $response->assertDontSee('Produk Unggulan');
    }

    public function test_home_page_shows_products_marked_as_featured_with_their_own_card(): void
    {
        Product::query()->whereIn('name', ['Peti', 'Lunaris'])->update(['is_featured' => true]);
        Product::query()->where('name', 'Brankas')->update(['is_featured' => true, 'is_active' => false]);
        Product::query()->where('name', 'Kantong')->update(['is_featured' => true, 'available_until' => now()->subDay()]);

        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSeeInOrder(['Rank Populer', 'Produk Unggulan', 'Lunaris', 'Peti', 'Berita Terbaru'])
            ->assertDontSee('Brankas')
            ->assertDontSee('Kantong');
    }

    public function test_home_page_shows_only_live_promo_banners_in_order(): void
    {
        $server = Server::query()->where('slug', 'evertalemc')->firstOrFail();
        PromoBanner::factory()->for($server)->create(['title' => 'Banner kedua', 'sort_order' => 2]);
        PromoBanner::factory()->for($server)->create(['title' => 'Banner pertama', 'sort_order' => 1, 'image_path' => 'images/banner-evertalemc.png']);
        PromoBanner::factory()->for($server)->inactive()->create(['title' => 'Banner disembunyikan']);
        PromoBanner::factory()->for($server)->scheduled()->create(['title' => 'Banner belum mulai']);
        PromoBanner::factory()->for($server)->ended()->create(['title' => 'Banner sudah lewat']);

        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSeeInOrder(['Banner pertama', 'Banner kedua'])
            ->assertSee(asset('images/banner-evertalemc.png'), false)
            ->assertSee('aria-label="Ke banner 2"', false)
            ->assertDontSee('Banner disembunyikan')
            ->assertDontSee('Banner belum mulai')
            ->assertDontSee('Banner sudah lewat');
    }

    public function test_banner_cta_links_to_its_url_and_external_links_open_in_a_new_tab(): void
    {
        $server = Server::query()->where('slug', 'evertalemc')->firstOrFail();
        PromoBanner::factory()->for($server)->create(['cta_label' => 'Gabung Discord', 'cta_url' => 'https://discord.gg/evertale']);
        PromoBanner::factory()->for($server)->create(['cta_label' => 'Ke store', 'cta_url' => '/evertalemc/store']);

        $this->get(route('evertalemc.home'))
            ->assertSeeInOrder(['href="https://discord.gg/evertale"', 'target="_blank" rel="noopener"', 'Gabung Discord'], false)
            ->assertSee('href="/evertalemc/store"', false);
    }

    public function test_home_page_hides_the_carousel_without_banners(): void
    {
        $this->get(route('evertalemc.home'))->assertOk()->assertDontSee('aria-label="Banner promo"', false);
    }

    public function test_promo_banner_seeder_recreates_the_initial_banners_once(): void
    {
        $this->seed(PromoBannerSeeder::class);
        $this->seed(PromoBannerSeeder::class);

        $this->assertSame(3, PromoBanner::query()->count());
        $this->get(route('evertalemc.home'))->assertSeeInOrder(['Season 3 Sale', 'Rank Eclipsion', 'mulai 10 Coin']);
    }

    public function test_store_opens_the_first_category_and_marks_store_as_active(): void
    {
        $response = $this->visitStoreAsPlayer(route('evertalemc.store'));

        $response->assertOk();
        $response->assertSeeInOrder(['Balance', 'Rank', 'Tags', 'Fishing Rod']);
        $response->assertSee('Harta Karun');
        $response->assertSeeInOrder(['href="'.route('evertalemc.store.category', 'balance').'"', 'aria-current="page"'], false);
    }

    public function test_rank_category_lists_paid_ranks_in_order_with_their_discounted_price(): void
    {
        $response = $this->visitStoreAsPlayer(route('evertalemc.store.category', 'rank'));

        $response->assertOk();
        $response->assertSeeInOrder(['Noctis', 'Crescent', 'Lunaris', 'Selene', 'Moonveil', 'Eclipsion']);
        $response->assertDontSee('Everie');
        $response->assertSee('Diskon hingga 25%');
        $response->assertSeeInOrder(['Lunaris', '200', '150', 'Coin'], false);
        $response->assertSee('images/ranks/lunaris-prefix.png', false);
    }

    public function test_tag_and_item_categories_render_their_own_card_details(): void
    {
        $this->visitStoreAsPlayer(route('evertalemc.store.category', 'tags'))
            ->assertOk()
            ->assertSee('[Legend]')
            ->assertSee('color: #c77be6', false);

        $this->visitStoreAsPlayer(route('evertalemc.store.category', 'fishing-rod'))
            ->assertOk()
            ->assertSee('Legendary')
            ->assertSee('Luck of the Sea III');
    }

    public function test_hidden_products_and_categories_are_not_shown(): void
    {
        Product::query()->where('slug', 'noctis')->update(['is_active' => false]);
        $this->category('tags')->update(['is_active' => false]);

        $response = $this->visitStoreAsPlayer(route('evertalemc.store.category', 'rank'));
        $response->assertDontSee('Noctis');
        $response->assertDontSee(route('evertalemc.store.category', 'tags'));

        $this->visitStoreAsPlayer(route('evertalemc.store.category', 'tags'))->assertNotFound();
    }

    public function test_unknown_category_returns_not_found(): void
    {
        $this->visitStoreAsPlayer(route('evertalemc.store.category', 'tidak-ada'))->assertNotFound();
    }

    public function test_price_changes_from_the_admin_panel_show_up_in_the_store(): void
    {
        Product::query()->where('slug', 'brankas')->update([
            'price_coins' => 80,
            'discount_type' => DiscountType::Fixed,
            'discount_value' => 30,
        ]);

        $this->visitStoreAsPlayer(route('evertalemc.store.category', 'balance'))
            ->assertSeeInOrder(['Brankas', '-30 Coin', '80', '50', 'Coin']);
    }

    public function test_empty_category_shows_an_empty_state(): void
    {
        ProductCategory::factory()->for($this->category('rank')->server)->create(['name' => 'Kits', 'slug' => 'kits', 'sort_order' => 99]);

        $this->visitStoreAsPlayer(route('evertalemc.store.category', 'kits'))
            ->assertOk()
            ->assertSee('Belum ada produk di Kits');
    }

    public function test_unknown_page_shows_the_custom_not_found_page(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee(route('evertalemc.home'));
    }

    public function test_gallery_page_shows_sample_posts_as_a_grid_and_is_linked_from_the_menu(): void
    {
        $this->get(route('evertalemc.gallery'))
            ->assertOk()
            ->assertSee('Gallery EvertaleMC')
            ->assertSee('data-gallery-filter="Build Pemain"', false)
            ->assertSee('data-gallery-open="gallery-post-0"', false)
            ->assertSee('id="gallery-post-0"', false)
            ->assertSee('data-gallery-play="MmB9b5njVbA"', false)
            ->assertSee('Tambahkan komentar');

        $this->get(route('evertalemc.home'))->assertSee('href="'.route('evertalemc.gallery').'"', false);
    }
}
