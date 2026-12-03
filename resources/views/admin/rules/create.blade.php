<x-layouts.admin title="Tambah Bagian Rules" active="rules" description="Bagian baru di halaman Rules {{ $adminServer->name }}.">
    @include('admin.rules.form', [
        'action' => route('admin.rules.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan bagian',
    ])
</x-layouts.admin>
