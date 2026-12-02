<x-layouts.admin title="Tambah Paket Coin" active="coin-packages" description="Paket top up baru. Berlaku di semua server.">
    @include('admin.coin-packages.form', [
        'action' => route('admin.coin-packages.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan paket',
    ])
</x-layouts.admin>
