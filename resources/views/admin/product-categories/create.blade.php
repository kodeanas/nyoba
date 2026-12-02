<x-layouts.admin title="Tambah Kategori" active="product-categories" description="Kategori baru untuk store {{ $adminServer->name }}.">
    @include('admin.product-categories.form', [
        'action' => route('admin.product-categories.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan kategori',
    ])
</x-layouts.admin>
