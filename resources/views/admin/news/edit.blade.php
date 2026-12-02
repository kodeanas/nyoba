<x-layouts.admin title="Ubah Berita" active="news" description="{{ $post->title }}">
    @include('admin.news.form', [
        'action' => route('admin.news.update', $post),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
