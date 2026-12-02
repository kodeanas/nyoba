<x-layouts.admin title="Ubah Paket Coin" active="coin-packages" description="{{ $package->name }} · berlaku di semua server.">
    @include('admin.coin-packages.form', [
        'action' => route('admin.coin-packages.update', $package),
        'method' => 'PUT',
        'submitLabel' => 'Simpan perubahan',
    ])
</x-layouts.admin>
