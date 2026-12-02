<x-layouts.admin title="Tulis Berita" active="news" description="Berita baru — tampil di semua server.">
    @include('admin.news.form', [
        'action' => route('admin.news.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan berita',
    ])
</x-layouts.admin>
