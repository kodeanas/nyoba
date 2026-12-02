{{--
    Paket top up Coin (global, semua server).
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\CoinPackage> $packages
--}}
@php
    use App\Models\CoinPackage;
@endphp

<x-layouts.admin title="Paket Coin" active="coin-packages"
    description="Paket top up Coin yang bisa dibeli pemain pakai QRIS. Berlaku di semua server karena dompet Coin dipakai bersama.">
    <x-slot:actions>
        <a href="{{ route('admin.coin-packages.create') }}" class="btn-block bg-gold-400 text-sm text-ink-950">
            <x-icon name="plus" /> Tambah Paket
        </a>
    </x-slot:actions>

    @if ($packages->isEmpty())
        <div class="card grid place-items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="coins" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">Belum ada paket Coin</h2>
            <p class="mt-1 text-sm text-iron-400">Selama kosong, pemain belum bisa top up.</p>
            <a href="{{ route('admin.coin-packages.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Paket
            </a>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($packages as $package)
                <li class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
                    <div class="flex min-w-0 flex-1 items-center gap-4">
                        <span class="grid size-12 shrink-0 place-items-center rounded-full border-4 border-gold-600 bg-gold-400 font-display text-lg text-gold-800" aria-hidden="true">C</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold text-white">{{ $package->name }}</p>
                                @if ($package->badge)
                                    <span class="rounded bg-gold-400 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950">{{ $package->badge }}</span>
                                @endif
                                @unless ($package->is_active)
                                    <span class="rounded-full bg-white/5 px-2.5 py-0.5 text-xs font-bold text-iron-400">Disembunyikan</span>
                                @endunless
                            </div>
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                <x-coin-price :amount="$package->coin_amount" size="sm" />
                                <span class="font-bold text-white">{{ CoinPackage::formatRupiah($package->price) }}</span>
                                <span class="text-xs text-iron-500">{{ CoinPackage::formatRupiah($package->pricePerCoin()) }}/Coin · #{{ $package->sort_order }} · {{ $package->paid_top_ups_count }}× terjual</span>
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 justify-end gap-2">
                        <a href="{{ route('admin.coin-packages.edit', $package) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                            <x-icon name="pencil" /> Ubah
                        </a>
                        <form method="POST" action="{{ route('admin.coin-packages.destroy', $package) }}" data-confirm="Hapus paket {{ $package->name }}? Riwayat top up-nya tetap tersimpan.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-300 transition hover:bg-red-500/20">
                                <x-icon name="trash" /> Hapus
                            </button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
