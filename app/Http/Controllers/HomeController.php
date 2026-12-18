<?php

namespace App\Http\Controllers;

use App\Models\NewsPost;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use App\Services\ServerStatus;
use App\Services\StoreBuyers;
use App\Services\VoteParty;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;

/**
 * Beranda EvertaleMC. Banner promo dari admin; section Rank Populer & Produk Unggulan diambil dari katalog store.
 */
class HomeController extends Controller
{
    /** Jumlah rank di section "Rank Populer". */
    private const FEATURED_RANK_LIMIT = 4;

    /** Jumlah produk di section "Produk Unggulan" (dipilih admin lewat saklar produk unggulan). */
    public const FEATURED_PRODUCT_LIMIT = 8;

    /** Jumlah berita di section "Berita Terbaru". */
    private const LATEST_NEWS_LIMIT = 3;

    /** Tombol situs vote di kotak Vote Party; sisanya di halaman Vote. */
    private const VOTE_SITE_LIMIT = 2;

    public function __invoke(VoteParty $voteParty, ServerStatus $serverStatus, StoreBuyers $storeBuyers): View
    {
        $economy = $serverStatus->economy();
        $server = Server::query()->where('slug', StoreController::SERVER_SLUG)->firstOrFail();

        $rankCategory = $this->firstActiveCategoryOfType($server, ProductDisplayType::Rank);

        return view('home', [
            'server' => $server,
            'latestNews' => NewsPost::query()->forReaders()->withCount(['visibleComments', 'likes'])->limit(self::LATEST_NEWS_LIMIT)->get(),
            'promoBanners' => $server->promoBanners()->live()->ordered()->get(),
            'featuredProducts' => $this->featuredProductsOf($server),
            'rankCategory' => $rankCategory,
            'featuredRanks' => $rankCategory ? $this->featuredRanksOf($rankCategory) : new Collection,
            'voteParty' => $voteParty->status(),
            'serverStatus' => $serverStatus,
            'topBalances' => $economy['top'] ?? [],
            'topBalancesUpdatedAt' => $economy['receivedAt'] ?? null,
            'topCustomer' => $storeBuyers->topCustomer($server),
            'latestBuyers' => $storeBuyers->latest($server),
            'voteSites' => $server->voteSites()->active()->ordered()->limit(self::VOTE_SITE_LIMIT)->get(),
        ]);
    }

    /**
     * Produk unggulan yang sedang dijual, dari kategori yang tampil. Urut kategori, lalu urutan produk.
     *
     * @return Collection<int, Product>
     */
    private function featuredProductsOf(Server $server): Collection
    {
        return Product::query()
            ->with('category')
            ->whereHas('category', fn ($query) => $query->where('server_id', $server->id)->active())
            ->where('is_featured', true)
            ->active()
            ->onSale()
            ->orderBy(ProductCategory::query()->select('sort_order')->whereColumn('product_categories.id', 'products.product_category_id'))
            ->ordered()
            ->limit(self::FEATURED_PRODUCT_LIMIT)
            ->get();
    }

    private function firstActiveCategoryOfType(Server $server, ProductDisplayType $type): ?ProductCategory
    {
        return $server->productCategories()->active()->where('display_type', $type)->ordered()->first();
    }

    /**
     * @return Collection<int, Product>
     */
    private function activeProductsOf(ProductCategory $category): Collection
    {
        return $category->products()->active()->ordered()->get()->each->setRelation('category', $category);
    }

    /**
     * Belum ada data penjualan: rank ber-badge (mis. Terlaris) didahulukan, sisanya sesuai urutan, lalu ditampilkan urut tingkat.
     *
     * @return Collection<int, Product>
     */
    private function featuredRanksOf(ProductCategory $category): Collection
    {
        return $this->activeProductsOf($category)
            ->sortBy(fn (Product $rank): int => $rank->badge ? 0 : 1)
            ->take(self::FEATURED_RANK_LIMIT)
            ->sortKeys()
            ->values();
    }
}
