<x-layouts.admin title="Tambah Produk" active="products" description="Produk baru untuk store {{ $adminServer->name }}.">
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
        @include('admin.products.form', [
            'action' => route('admin.products.store'),
            'method' => 'POST',
            'submitLabel' => 'Simpan produk',
        ])
    @endif
</x-layouts.admin>
