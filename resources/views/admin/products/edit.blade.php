<x-layouts.admin title="Ubah Produk" active="products" description="{{ $product->name }} · {{ $product->category->name }} · store {{ $adminServer->name }}.">
    @include('admin.products.form', [
        'action' => route('admin.products.update', $product),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
