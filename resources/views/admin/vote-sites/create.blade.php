<x-layouts.admin title="Tambah Situs Vote" active="vote-sites" description="Situs vote baru untuk {{ $adminServer->name }}.">
    @include('admin.vote-sites.form', [
        'action' => route('admin.vote-sites.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan situs',
    ])
</x-layouts.admin>
