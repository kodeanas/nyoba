<x-layouts.admin title="Ubah Kategori" active="product-categories" description="{{ $category->name }} · store {{ $adminServer->name }}.">
    @include('admin.product-categories.form', [
        'action' => route('admin.product-categories.update', $category),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
