<x-layouts.admin title="Ubah Situs Vote" active="vote-sites" description="{{ $voteSite->name }} · {{ $adminServer->name }}.">
    @include('admin.vote-sites.form', [
        'action' => route('admin.vote-sites.update', $voteSite),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
