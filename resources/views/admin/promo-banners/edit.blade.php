<x-layouts.admin title="Ubah Banner" active="promo-banners" description="{{ $banner->title }} · beranda {{ $adminServer->name }}.">
    @include('admin.promo-banners.form', [
        'action' => route('admin.promo-banners.update', $banner),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
