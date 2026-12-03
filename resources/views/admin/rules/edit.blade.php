<x-layouts.admin title="Ubah Bagian Rules" active="rules" description="{{ $ruleSection->title }} · {{ $adminServer->name }}.">
    @include('admin.rules.form', [
        'action' => route('admin.rules.update', $ruleSection),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
