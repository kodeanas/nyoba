<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\Setting;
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
    public function index(Request $request): View
    {
        return $this->render($request, null);
    }

    /**
     * Store dengan kategori terpilih, mis. /evertalemc/store/rank.
     */
    public function show(Request $request, string $categorySlug): View
    {
        return $this->render($request, $categorySlug);
    }

    /**
     * Halaman detail produk, mis. /evertalemc/store/rank/lunaris. Belum masuk nickname = diarahkan ke form dulu,
     * lalu kembali ke produk ini setelah masuk.
     */
    public function product(Request $request, string $categorySlug, string $productSlug): View|RedirectResponse
    {
        $server = $this->server();

        $product = $server->findActiveProduct($categorySlug, $productSlug);
        $category = $product->category;
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        $categoryProducts = $this->productsOf($category);

        return view('store-product', [
            'server' => $server,
            'player' => $player,
            'coinBalance' => $player->coin_balance,
            'whatsappAvailable' => filled(Setting::get(Setting::WHATSAPP_ADMIN_NUMBER)),
            'category' => $category,
            'product' => $product,
            'categoryProductCount' => $categoryProducts->count(),
            'relatedProducts' => $categoryProducts->reject(fn (Product $other): bool => $other->is($product))->take(self::RELATED_PRODUCT_LIMIT)->values(),
        ]);
    }

    private function server(): Server
    {
        return Server::query()->where('slug', self::SERVER_SLUG)->firstOrFail();
    }

    private function render(Request $request, ?string $categorySlug): View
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

        return view('store', [
            'server' => $server,
            'player' => $player,
            'coinBalance' => $player?->coin_balance ?? 0,
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
            'products' => $player && $selectedCategory ? $this->productsOf($selectedCategory) : new Collection,
        ]);
    }

    /**
     * @return Collection<int, Product>
     */
    private function productsOf(ProductCategory $category): Collection
    {
        return $category->products()->active()->ordered()->get()->each->setRelation('category', $category);
    }
}
