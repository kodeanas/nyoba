<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\Setting;
use App\PurchaseQuote;
use App\RankStanding;
use App\Services\RankUpgrade;
use App\Services\StoreBuyers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman store publik EvertaleMC. Isi store baru tampil setelah pemain memasukkan nickname (lihat StoreAccessController).
 */
class StoreController extends Controller
{
    /** Server yang store-nya sudah buka. Server lain masih Coming Soon. */
    public const SERVER_SLUG = 'evertalemc';

    /** Jumlah produk lain yang ditampilkan di bawah halaman detail. */
    private const RELATED_PRODUCT_LIMIT = 3;

    /**
     * Store tanpa kategori di URL: tampilkan kategori pertama.
     */
    public function index(Request $request, RankUpgrade $rankUpgrade, StoreBuyers $storeBuyers): View
    {
        return $this->render($request, $rankUpgrade, $storeBuyers, null);
    }

    /**
     * Store dengan kategori terpilih, mis. /evertalemc/store/rank.
     */
    public function show(Request $request, RankUpgrade $rankUpgrade, StoreBuyers $storeBuyers, string $categorySlug): View
    {
        return $this->render($request, $rankUpgrade, $storeBuyers, $categorySlug);
    }

    /**
     * Halaman detail produk, mis. /evertalemc/store/rank/lunaris. Belum masuk nickname = diarahkan ke form dulu,
     * lalu kembali ke produk ini setelah masuk.
     */
    public function product(Request $request, RankUpgrade $rankUpgrade, string $categorySlug, string $productSlug): View|RedirectResponse
    {
        $server = $this->server();

        $product = $server->findActiveProduct($categorySlug, $productSlug);
        $category = $product->category;
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        $categoryProducts = $this->productsOf($category);
        $standing = $rankUpgrade->standingFor($category, $player);
        $relatedProducts = $categoryProducts->reject(fn (Product $other): bool => $other->is($product))->take(self::RELATED_PRODUCT_LIMIT)->values();

        return view('store-product', [
            'server' => $server,
            'player' => $player,
            'whatsappAvailable' => filled(Setting::get(Setting::WHATSAPP_ADMIN_NUMBER)),
            'category' => $category,
            'product' => $product,
            'standing' => $standing,
            'upgradeExample' => $product->isCustom() ? null : $rankUpgrade->exampleQuote($category, $categoryProducts, $standing, $product),
            'quotes' => $rankUpgrade->quotesForPlayer($product, $player),
            'purchaseCount' => $product->purchase_limit === null ? 0 : Order::countPurchasesTowardsLimit($player, $product),
            'categoryProductCount' => $categoryProducts->count(),
            'relatedProducts' => $relatedProducts,
            'cardQuotes' => $this->quotesByProduct($rankUpgrade, $relatedProducts, $player),
        ]);
    }

    private function server(): Server
    {
        return Server::query()->where('slug', self::SERVER_SLUG)->firstOrFail();
    }

    private function render(Request $request, RankUpgrade $rankUpgrade, StoreBuyers $storeBuyers, ?string $categorySlug): View
    {
        $server = $this->server();
        $player = StoreAccessController::currentPlayer($request);

        $categories = $server->productCategories()
            ->active()
            ->ordered()
            ->withCount(['products' => fn ($query) => $query->active()])
            ->get();

        $selectedCategory = $categorySlug === null
            ? $categories->first()
            : $categories->firstWhere('slug', $categorySlug);

        abort_if($categorySlug !== null && $selectedCategory === null, 404);

        $products = $player && $selectedCategory ? $this->productsOf($selectedCategory) : new Collection;
        $standing = $player && $selectedCategory ? $rankUpgrade->standingFor($selectedCategory, $player) : RankStanding::none();

        return view('store', [
            'server' => $server,
            'player' => $player,
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
            'products' => $products,
            'standing' => $standing,
            'upgradeExample' => $player && $selectedCategory ? $rankUpgrade->exampleQuote($selectedCategory, $products, $standing) : null,
            'topCustomer' => $storeBuyers->topCustomer($server),
            'latestBuyers' => $storeBuyers->latest($server),
            'playerRank' => $rankUpgrade->displayRankFor($server, $player),
            'cardQuotes' => $this->quotesByProduct($rankUpgrade, $products, $player),
        ]);
    }

    /**
     * Harga tiap produk untuk kartu store, sesuai rank yang dimiliki pemain.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, non-empty-list<PurchaseQuote>>
     */
    private function quotesByProduct(RankUpgrade $rankUpgrade, Collection $products, ?Player $player): array
    {
        return $products->mapWithKeys(fn (Product $product): array => [$product->id => $rankUpgrade->quotesForPlayer($product, $player)])->all();
    }

    /**
     * @return Collection<int, Product>
     */
    private function productsOf(ProductCategory $category): Collection
    {
        return $category->products()->active()->onSale()->ordered()->get()->each->setRelation('category', $category);
    }
}
