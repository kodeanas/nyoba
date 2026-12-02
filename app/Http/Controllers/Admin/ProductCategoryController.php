<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\ProductCategoryRequest;
use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kategori produk milik server yang sedang dikelola di panel admin.
 */
class ProductCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $server = $this->currentServer($request);

        return view('admin.product-categories.index', [
            'categories' => $server->productCategories()->ordered()->withCount('products')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $server = $this->currentServer($request);

        return view('admin.product-categories.create', [
            'category' => new ProductCategory([
                'icon' => 'package',
                'display_type' => ProductDisplayType::Item,
                'sort_order' => (int) $server->productCategories()->max('sort_order') + 1,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(ProductCategoryRequest $request): RedirectResponse
    {
        $category = $this->currentServer($request)->productCategories()->create($request->validated());

        return redirect()->route('admin.product-categories.index')
            ->with('status', "Kategori {$category->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, ProductCategory $productCategory): View
    {
        $this->ensureBelongsToCurrentServer($request, $productCategory);

        return view('admin.product-categories.edit', [
            'category' => $productCategory->loadCount('products'),
        ]);
    }

    public function update(ProductCategoryRequest $request, ProductCategory $productCategory): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $productCategory);

        $productCategory->update($request->validated());

        return redirect()->route('admin.product-categories.index')
            ->with('status', "Kategori {$productCategory->name} berhasil diperbarui.");
    }

    /**
     * Kategori yang masih punya produk tidak boleh dihapus, supaya produknya tidak ikut hilang.
     */
    public function destroy(Request $request, ProductCategory $productCategory): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $productCategory);

        if ($productCategory->products()->exists()) {
            return redirect()->route('admin.product-categories.index')
                ->with('error', "Kategori {$productCategory->name} masih punya produk. Pindahkan atau hapus produknya dulu.");
        }

        $productCategory->delete();

        return redirect()->route('admin.product-categories.index')
            ->with('status', "Kategori {$productCategory->name} berhasil dihapus.");
    }

    private function currentServer(Request $request): Server
    {
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        abort_unless($server instanceof Server, 404, 'Belum ada server. Jalankan seeder server terlebih dahulu.');

        return $server;
    }

    private function ensureBelongsToCurrentServer(Request $request, ProductCategory $productCategory): void
    {
        abort_unless($productCategory->server_id === $this->currentServer($request)->id, 404);
    }
}
