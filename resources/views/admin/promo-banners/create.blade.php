<x-layouts.admin title="Tambah Banner" active="promo-banners" description="Banner promo baru untuk beranda {{ $adminServer->name }}.">
    @include('admin.promo-banners.form', [
        'action' => route('admin.promo-banners.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan banner',
    ])
</x-layouts.admin>
