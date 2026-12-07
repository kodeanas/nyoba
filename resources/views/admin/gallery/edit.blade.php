<x-layouts.admin title="Ubah Postingan Gallery" active="gallery" description="Postingan #{{ $post->id }} di gallery {{ $adminServer->name }}.">
    @include('admin.gallery.form', [
        'action' => route('admin.gallery.update', $post),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
