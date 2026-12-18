<?php

namespace App\Http\Controllers\Admin;

use App\BundleItem;
use App\FulfillmentMode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Produk store milik server yang sedang dikelola di panel admin.
 */
class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $server = $this->currentServer($request);
        $categories = $server->productCategories()->ordered()->withCount('products')->get();
        $selectedCategory = $categories->firstWhere('id', $request->integer('kategori'));

        $products = Product::query()
            ->with('category')
            ->whereIn('product_category_id', $selectedCategory ? [$selectedCategory->id] : $categories->modelKeys())
            ->when($request->filled('cari'), fn ($query) => $query->whereLike('name', '%'.$request->string('cari')->trim().'%'))
            ->orderBy(ProductCategory::query()->select('sort_order')->whereColumn('product_categories.id', 'products.product_category_id'))
            ->ordered()
            ->paginate(25)
            ->withQueryString();

        return view('admin.products.index', [
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
            'products' => $products,
            'search' => (string) $request->string('cari')->trim(),
        ]);
    }

    public function create(Request $request): View
    {
        $categories = $this->selectableCategories($request);
        $category = $categories->firstWhere('id', $request->integer('kategori')) ?? $categories->first();

        return view('admin.products.create', [
            'categories' => $categories,
            'bundleItemChoices' => $this->bundleItemChoices($request),
            'product' => new Product([
                'product_category_id' => $category?->id,
                'sort_order' => $category ? (int) $category->products()->max('sort_order') + 1 : 1,
                'is_active' => true,
                'benefits' => [],
                'delivery_commands' => [],
                'type_attributes' => [],
            ]),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = Product::query()->create($this->productAttributes($request, null));

        return redirect()->route('admin.products.index', ['kategori' => $product->product_category_id])
            ->with('status', "Produk {$product->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, Product $product): View
    {
        $this->ensureBelongsToCurrentServer($request, $product);

        return view('admin.products.edit', [
            'categories' => $this->selectableCategories($request),
            'bundleItemChoices' => $this->bundleItemChoices($request),
            'product' => $product,
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $product);

        $previousImages = $product->images ?? [];
        $product->update($this->productAttributes($request, $product));

        foreach (array_diff($previousImages, $product->images ?? []) as $removedPath) {
            $this->deleteUploadedImage($removedPath);
        }

        return redirect()->route('admin.products.index', ['kategori' => $product->product_category_id])
            ->with('status', "Produk {$product->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $product);

        $bundleNames = $product->bundlesContaining()->pluck('name');
        if ($bundleNames->isNotEmpty()) {
            return redirect()->route('admin.products.index', ['kategori' => $product->product_category_id])
                ->with('error', "{$product->name} masih dipakai di paket {$bundleNames->join(', ', ' dan ')}. Keluarkan dulu dari paketnya, atau sembunyikan produknya saja.");
        }

        $product->delete();

        foreach ([...array_values($product->type_attributes ?? []), ...($product->images ?? [])] as $value) {
            $this->deleteUploadedImage($value);
        }

        return redirect()->route('admin.products.index', ['kategori' => $product->product_category_id])
            ->with('status', "Produk {$product->name} berhasil dihapus.");
    }

    /**
     * Kategori berpilihan durasi: harga & command disimpan per durasi; kolom harga produk diisi harga termurah
     * (untuk urutan), sedangkan kolom diskon/command/durasi produk tidak disentuh.
     * Harga durasi yang sudah tidak ada di kategori tetap tersimpan, siapa tahu durasinya dipakai lagi.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function withPricing(ProductRequest $request, array $attributes, ?Product $product): array
    {
        if (! $request->usesDurationOptions()) {
            return $attributes;
        }

        $submittedPrices = array_intersect_key($attributes['duration_prices'] ?? [], array_flip($request->durationOptionKeys()));
        $prices = array_filter(array_map(fn (array $row): int => (int) ($row['price'] ?? 0), $submittedPrices));

        return [
            ...$attributes,
            'duration_prices' => array_replace($product?->duration_prices ?? [], $submittedPrices),
            'price' => $prices === [] ? (int) ($product?->price ?? Order::MINIMUM_PAYMENT) : min($prices),
        ];
    }

    /**
     * Data tervalidasi + path gambar: upload baru menggantikan yang lama, centang "hapus" mengosongkan,
     * selain itu gambar lama tetap dipakai. Gambar milik tipe lain (kategori diganti) ikut dibuang.
     *
     * @return array<string, mixed>
     */
    private function productAttributes(ProductRequest $request, ?Product $product): array
    {
        $attributes = $this->withPricing($request, $request->safe()->except(['images', 'remove_images', 'gallery_images', 'image_order']), $product);
        $previousTypeAttributes = $product?->type_attributes ?? [];
        $typeAttributes = $attributes['type_attributes'] ?? [];
        $imageKeys = array_keys($request->selectedDisplayType()?->imageFields() ?? []);

        foreach ($imageKeys as $key) {
            $previousPath = $previousTypeAttributes[$key] ?? null;
            $uploadedImage = $request->file("images.{$key}");

            if ($uploadedImage !== null) {
                $this->deleteUploadedImage($previousPath);
                $typeAttributes[$key] = $uploadedImage->store(Product::IMAGE_DIRECTORY, 'public');
            } elseif ($request->boolean("remove_images.{$key}")) {
                $this->deleteUploadedImage($previousPath);
                $typeAttributes[$key] = null;
            } else {
                $typeAttributes[$key] = $previousPath;
            }
        }

        foreach ($previousTypeAttributes as $key => $previousPath) {
            if (! in_array($key, $imageKeys, true)) {
                $this->deleteUploadedImage($previousPath);
            }
        }

        return [
            ...$attributes,
            'type_attributes' => $typeAttributes,
            'images' => array_map(
                fn (string|UploadedFile $image): string => $image instanceof UploadedFile ? $image->store(Product::IMAGE_DIRECTORY, 'public') : $image,
                $request->orderedImages(),
            ) ?: null,
            'custom_fields' => $request->validated('fulfillment_mode') === FulfillmentMode::Manual->value
                ? $this->customFieldsWithKeys($attributes['custom_fields'] ?? [])
                : null,
        ];
    }

    /**
     * Beri key unik ke tiap isian (dari namanya), dipakai sebagai nama input di form pembelian.
     *
     * @param  list<array{label: string, type: string, required: bool, placeholder: string|null}>  $fields
     * @return list<array{key: string, label: string, type: string, required: bool, placeholder: string|null}>
     */
    private function customFieldsWithKeys(array $fields): array
    {
        $usedKeys = [];

        return array_map(function (array $field) use (&$usedKeys): array {
            $baseKey = Str::slug($field['label']) ?: 'isian';
            $key = $baseKey;

            for ($suffix = 2; in_array($key, $usedKeys, true); $suffix++) {
                $key = $baseKey.'-'.$suffix;
            }

            $usedKeys[] = $key;

            return ['key' => $key, ...$field];
        }, $fields);
    }

    /**
     * Hapus file hasil upload. Aset bawaan (images/...) dan nilai non-gambar diabaikan.
     */
    private function deleteUploadedImage(mixed $path): void
    {
        if (is_string($path) && str_starts_with($path, Product::IMAGE_DIRECTORY.'/')) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Pilihan isi paket: produk otomatis di server ini (bukan paket, bukan custom) per pilihan beli yang punya command.
     * Rank hanya pilihan Permanen. Nilainya "id-produk:pilihan", sama dengan yang dibaca ProductRequest.
     *
     * @return list<array{value: string, label: string, group: string, price: int, is_rank: bool, is_hidden: bool}>
     */
    private function bundleItemChoices(Request $request): array
    {
        $products = Product::query()
            ->with('category')
            ->whereHas('category', fn ($query) => $query
                ->where('server_id', $this->currentServer($request)->id)
                ->where('display_type', '!=', ProductDisplayType::Bundle))
            ->where('fulfillment_mode', FulfillmentMode::Automatic)
            ->orderBy(ProductCategory::query()->select('sort_order')->whereColumn('product_categories.id', 'products.product_category_id'))
            ->ordered()
            ->get();
        $choices = [];

        foreach ($products as $product) {
            foreach ($product->purchaseOptions() as $option) {
                $item = new BundleItem($product, $option);
                $hasCommands = array_filter($option->deliveryCommands, fn (string $command): bool => trim($command) !== '') !== [];

                if (! $hasCommands || ($item->isRank() && $option->durationDays !== null)) {
                    continue;
                }

                $choices[] = [
                    'value' => "{$product->id}:{$option->key}",
                    'label' => $item->label(),
                    'group' => $product->category->name,
                    'price' => $item->value(),
                    'is_rank' => $item->isRank(),
                    'is_hidden' => ! $product->is_active || ! $product->category->is_active,
                ];
            }
        }

        return $choices;
    }

    /**
     * Kategori yang boleh dipakai produk: milik server ini dan tipenya sudah tersedia.
     *
     * @return Collection<int, ProductCategory>
     */
    private function selectableCategories(Request $request): Collection
    {
        return $this->currentServer($request)->productCategories()
            ->whereIn('display_type', ProductDisplayType::available())
            ->ordered()
            ->get();
    }

    private function currentServer(Request $request): Server
    {
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        abort_unless($server instanceof Server, 404, 'Belum ada server. Jalankan seeder server terlebih dahulu.');

        return $server;
    }

    private function ensureBelongsToCurrentServer(Request $request, Product $product): void
    {
        abort_unless($product->category->server_id === $this->currentServer($request)->id, 404);
    }
}
