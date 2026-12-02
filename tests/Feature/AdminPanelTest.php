<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\User;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->seed(ServerSeeder::class);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function adminPageProvider(): array
    {
        return [
            'dashboard' => ['admin.dashboard', '/dapur-belakang', 'Dashboard'],
            'kategori produk' => ['admin.product-categories.index', '/dapur-belakang/kategori-produk', 'Kategori Produk'],
            'produk' => ['admin.products.index', '/dapur-belakang/produk', 'Produk'],
            'pesanan' => ['admin.orders.index', '/dapur-belakang/pesanan', 'Pesanan'],
            'promo banner' => ['admin.promo-banners.index', '/dapur-belakang/promo-banner', 'Promo Banner'],
            'berita' => ['admin.news.index', '/dapur-belakang/berita', 'Berita'],
            'komentar' => ['admin.comments.index', '/dapur-belakang/komentar', 'Komentar'],
            'vote website' => ['admin.vote-sites.index', '/dapur-belakang/vote-website', 'Vote Website'],
            'paket coin' => ['admin.coin-packages.index', '/dapur-belakang/paket-coin', 'Paket Coin'],
            'top up' => ['admin.topups.index', '/dapur-belakang/topup', 'Top Up'],
            'global setting' => ['admin.settings', '/dapur-belakang/pengaturan', 'Global Setting'],
        ];
    }

    #[DataProvider('adminPageProvider')]
    public function test_admin_page_renders_with_its_menu_marked_active(string $routeName, string $path, string $title): void
    {
        $this->assertSame(url($path), route($routeName));

        $response = $this->get($path);

        $response->assertOk();
        $response->assertSee("<title>{$title} — Dapur Belakang</title>", false);
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $response->assertSeeInOrder(['href="'.route($routeName).'"', 'aria-current="page"'], false);
    }

    public function test_admin_sidebar_lists_every_menu(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertSeeInOrder([
            'Dashboard',
            'Kategori Produk',
            'Produk',
            'Pesanan',
            'Promo Banner',
            'Berita',
            'Komentar',
            'Vote Website',
            'Global Setting',
        ]);
    }

    public function test_public_pages_never_link_to_the_admin_panel(): void
    {
        $publicResponses = [
            $this->get(route('landing')),
            $this->get(route('evertalemc.home')),
            $this->get(route('evertalemc.store')),
            $this->withSession([StoreAccessController::SESSION_KEY => ['name' => 'Steve', 'edition' => 'java']])
                ->get(route('evertalemc.store')),
        ];

        foreach ($publicResponses as $response) {
            $response->assertOk();
            $response->assertDontSee('dapur-belakang');
        }
    }
}
