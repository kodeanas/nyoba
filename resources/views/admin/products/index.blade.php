{{--
    Daftar produk server aktif, bisa disaring per kategori dan dicari berdasarkan nama.
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\ProductCategory> $categories
    @var \App\Models\ProductCategory|null $selectedCategory
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\Product> $products
    @var string $search
--}}
@php
    $createUrl = route('admin.products.create', array_filter(['kategori' => $selectedCategory?->id]));
    $hasSelectableCategory = $categories->contains(fn ($category) => $category->display_type->isAvailable());
@endphp

<x-layouts.admin title="Produk" active="products"
    description="Produk store {{ $adminServer->name }}. Harga dalam Coin, berlaku untuk dompet Coin semua server.">
    @if ($hasSelectableCategory)
        <x-slot:actions>
            <a href="{{ $createUrl }}" class="btn-block bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Produk
            </a>
        </x-slot:actions>
    @endif

    @if ($categories->isEmpty())
        <div class="card grid place-items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="folder" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">Buat kategori dulu</h2>
            <p class="mt-1 text-sm text-iron-400">Setiap produk harus masuk ke satu kategori di {{ $adminServer->name }}.</p>
            <a href="{{ route('admin.product-categories.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Kategori
            </a>
        </div>
    @else
        {{-- Filter kategori + pencarian --}}
        <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <nav aria-label="Saring kategori" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
                @php $chipClass = 'inline-flex shrink-0 items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-semibold transition'; @endphp
                <a href="{{ route('admin.products.index', array_filter(['cari' => $search])) }}"
                    @if (! $selectedCategory) aria-current="page" @endif
                    @class([$chipClass, 'border-gold-400 bg-gold-400/10 text-gold-200' => ! $selectedCategory, 'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => $selectedCategory])>
                    Semua <span class="text-xs opacity-70">{{ $categories->sum('products_count') }}</span>
                </a>
                @foreach ($categories as $category)
                    @php $isSelected = $selectedCategory?->is($category); @endphp
                    <a href="{{ route('admin.products.index', array_filter(['kategori' => $category->id, 'cari' => $search])) }}"
                        @if ($isSelected) aria-current="page" @endif
                        @class([$chipClass, 'border-gold-400 bg-gold-400/10 text-gold-200' => $isSelected, 'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => ! $isSelected])>
                        <x-icon :name="$category->icon" class="size-4" />
                        {{ $category->name }} <span class="text-xs opacity-70">{{ $category->products_count }}</span>
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.products.index') }}" role="search" class="relative lg:w-72">
                @if ($selectedCategory)
                    <input type="hidden" name="kategori" value="{{ $selectedCategory->id }}">
                @endif
                <label for="cari" class="sr-only">Cari produk</label>
                <input id="cari" name="cari" type="search" value="{{ $search }}" placeholder="Cari nama produk…" class="admin-input mt-0">
            </form>
        </div>

        @if ($products->isEmpty())
            <div class="card grid place-items-center px-6 py-14 text-center">
                <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                    <x-icon name="package" class="size-7" />
                </span>
                @if ($search !== '')
                    <h2 class="mt-4 font-display text-xl text-white">Tidak ada produk "{{ $search }}"</h2>
                    <p class="mt-1 text-sm text-iron-400">Coba kata lain atau lihat semua kategori.</p>
                @else
                    <h2 class="mt-4 font-display text-xl text-white">Belum ada produk{{ $selectedCategory ? ' di '.$selectedCategory->name : '' }}</h2>
                    <p class="mt-1 text-sm text-iron-400">Produk baru langsung tampil di store setelah disimpan.</p>
                    @if ($hasSelectableCategory)
                        <a href="{{ $createUrl }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                            <x-icon name="plus" /> Tambah Produk
                        </a>
                    @endif
                @endif
            </div>
        @else
            <div class="card overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="hidden border-b border-white/8 text-xs font-bold uppercase tracking-wider text-iron-500 md:table-header-group">
                        <tr>
                            <th scope="col" class="px-5 py-3">Produk</th>
                            <th scope="col" class="px-5 py-3">Harga</th>
                            <th scope="col" class="hidden px-5 py-3 xl:table-cell">Durasi</th>
                            <th scope="col" class="px-5 py-3">Status</th>
                            <th scope="col" class="px-5 py-3 text-right"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($products as $product)
                            <tr class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-3 px-4 py-4 transition hover:bg-white/3 md:table-row md:p-0">
                                <td class="md:px-5 md:py-4">
                                    <div class="flex items-center gap-3">
                                        @include('admin.products.thumbnail', ['product' => $product])
                                        <div class="min-w-0">
                                            <p class="flex items-center gap-2 font-semibold text-white">
                                                <span class="truncate">{{ $product->name }}</span>
                                                @if ($product->badge)
                                                    <span class="shrink-0 rounded bg-gold-400/15 px-1.5 py-0.5 text-[10px] font-black uppercase text-gold-300">{{ $product->badge }}</span>
                                                @endif
                                            </p>
                                            <p class="truncate text-xs text-iron-500">
                                                {{ $product->category->name }} · <span class="font-mono">{{ $product->slug }}</span>
                                                @if ($product->isCustom())
                                                    · <span class="font-semibold text-amethyst-400">Custom</span>
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="row-start-2 md:px-5 md:py-4">
                                    @php
                                        $cheapestOption = $product->cheapestOption();
                                    @endphp
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-coin-price :amount="$cheapestOption->finalPriceCoins()"
                                            :old="$cheapestOption->hasDiscount() ? $cheapestOption->priceCoins : null" :from="$product->hasDurationOptions() && count($product->purchaseOptions()) > 1" size="sm" />
                                        @if ($cheapestOption->hasDiscount())
                                            <span class="rounded bg-red-500/15 px-1.5 py-0.5 text-[10px] font-black text-red-300">{{ $cheapestOption->discountLabel() }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="hidden px-5 py-4 text-iron-300 xl:table-cell">
                                    {{ $product->hasDurationOptions() ? $product->purchaseOptionsSummary() : $cheapestOption->label() }}
                                </td>
                                <td class="row-start-1 col-start-2 justify-self-end md:px-5 md:py-4">
                                    @if ($product->is_active && $product->category->is_active)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-2.5 py-1 text-xs font-bold text-emerald-400">
                                            <span class="size-1.5 rounded-full bg-emerald-400"></span> Tampil
                                        </span>
                                    @elseif ($product->is_active)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-gold-500/10 px-2.5 py-1 text-xs font-bold text-gold-300"
                                            title="Produk aktif, tapi kategorinya disembunyikan">
                                            <span class="size-1.5 rounded-full bg-gold-400"></span> Kategori disembunyikan
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/5 px-2.5 py-1 text-xs font-bold text-iron-400">
                                            <span class="size-1.5 rounded-full bg-iron-500"></span> Disembunyikan
                                        </span>
                                    @endif
                                </td>
                                <td class="row-start-2 col-start-2 md:px-5 md:py-4">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.products.edit', $product) }}"
                                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                                            <x-icon name="pencil" /> <span class="max-sm:sr-only">Ubah</span>
                                        </a>
                                        <form method="POST" action="{{ route('admin.products.destroy', $product) }}"
                                            data-confirm="Hapus produk {{ $product->name }}? Tindakan ini tidak bisa dibatalkan.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="inline-flex items-center gap-1.5 rounded-lg bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-300 transition hover:bg-red-500/20">
                                                <x-icon name="trash" /> <span class="max-sm:sr-only">Hapus</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($products->hasPages())
                <div class="mt-4">{{ $products->links() }}</div>
            @endif
        @endif
    @endif
</x-layouts.admin>
