<x-layouts.admin title="Tambah Postingan Gallery" active="gallery" description="Postingan baru di gallery {{ $adminServer->name }}.">
    @include('admin.gallery.form', [
        'action' => route('admin.gallery.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan postingan',
    ])
</x-layouts.admin>
