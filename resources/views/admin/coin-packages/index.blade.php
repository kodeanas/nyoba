{{--
    Paket top up Coin (global, semua server).
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\CoinPackage> $packages
    @var \App\CustomCoinTopUp $customTopUp
    @var string|null $customMinPrice  isian admin (null = bawaan)
    @var string|null $customMaxPrice
--}}
@php
    use App\CustomCoinTopUp;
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
            <p class="mt-1 text-sm text-iron-400">Selama kosong, pemain hanya bisa top up jumlah custom (bila aktif).</p>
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

    {{-- Top up jumlah custom --}}
    <form method="POST" action="{{ route('admin.coin-packages.custom') }}" class="card mt-6 space-y-5 p-5 sm:p-6" novalidate>
        @csrf
        @method('PUT')

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="font-display text-xl text-white">Top up jumlah custom</h2>
                <p class="mt-1 text-sm text-iron-400">Pemain mengetik sendiri jumlah Coin. Kurs tetap 1 Coin = {{ CoinPackage::formatRupiah(CustomCoinTopUp::PRICE_PER_COIN) }}, tanpa potongan.</p>
            </div>
            <label class="flex cursor-pointer items-center gap-3 rounded-lg bg-white/5 px-4 py-2.5">
                <span class="text-sm font-semibold text-white">Aktif</span>
                <input type="checkbox" name="enabled" value="1" class="peer sr-only" @checked(old('enabled', $customTopUp->isEnabled))>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="min_price" class="admin-label">Batas minimal (Rp)</label>
                <input id="min_price" name="min_price" type="text" inputmode="numeric" value="{{ old('min_price', $customMinPrice) }}"
                    class="admin-input font-mono" placeholder="{{ number_format(CustomCoinTopUp::DEFAULT_MIN_PRICE, 0, ',', '.') }}" @error('min_price') aria-invalid="true" @enderror>
                @error('min_price')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Kosong = {{ CoinPackage::formatRupiah(CustomCoinTopUp::DEFAULT_MIN_PRICE) }}. Sekarang: min. {{ number_format($customTopUp->minCoins(), 0, ',', '.') }} Coin.</p>
                @enderror
            </div>
            <div>
                <label for="max_price" class="admin-label">Batas maksimal (Rp)</label>
                <input id="max_price" name="max_price" type="text" inputmode="numeric" value="{{ old('max_price', $customMaxPrice) }}"
                    class="admin-input font-mono" placeholder="{{ number_format(CustomCoinTopUp::DEFAULT_MAX_PRICE, 0, ',', '.') }}" @error('max_price') aria-invalid="true" @enderror>
                @error('max_price')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Kosong = {{ CoinPackage::formatRupiah(CustomCoinTopUp::DEFAULT_MAX_PRICE) }} (batas QRIS). Sekarang: maks. {{ number_format($customTopUp->maxCoins(), 0, ',', '.') }} Coin.</p>
                @enderror
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="btn-block bg-gold-400 text-sm text-ink-950"><x-icon name="check" /> Simpan</button>
        </div>
    </form>
</x-layouts.admin>
