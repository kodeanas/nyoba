{{--
    Form tambah/ubah paket Coin. Kurs (Rp per Coin) dihitung langsung dari harga ÷ jumlah Coin (JS: [data-coin-package-form]).
    @var \App\Models\CoinPackage $package
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
--}}
@php
    use App\Models\CoinPackage;
@endphp

<form method="POST" action="{{ $action }}" class="max-w-2xl space-y-6" novalidate data-coin-package-form>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <section class="card space-y-5 p-5 sm:p-6">
        <div>
            <label for="name" class="admin-label">Nama paket</label>
            <input id="name" name="name" type="text" value="{{ old('name', $package->name) }}" maxlength="60" required class="admin-input" placeholder="mis. Peti Coin">
            @error('name') <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="coin_amount" class="admin-label">Jumlah Coin</label>
                <input id="coin_amount" name="coin_amount" type="number" min="1" step="1" inputmode="numeric" required
                    value="{{ old('coin_amount', $package->coin_amount) }}" class="admin-input" placeholder="500" data-coin-amount>
                @error('coin_amount') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="price" class="admin-label">Harga (Rupiah)</label>
                <div class="relative">
                    <span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-iron-400">Rp</span>
                    <input id="price" name="price" type="number" min="{{ CoinPackage::MIN_PRICE }}" max="{{ CoinPackage::MAX_PRICE }}" step="1" inputmode="numeric" required
                        value="{{ old('price', $package->price) }}" class="admin-input pl-9" placeholder="50000" data-coin-price>
                </div>
                @error('price') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <p class="flex items-center gap-2 rounded-lg bg-white/5 px-4 py-3 text-sm text-iron-300">
            <x-icon name="coins" class="shrink-0 text-gold-300" />
            <span>Kurs paket ini: <span class="font-semibold text-white" data-coin-rate>{{ $package->coin_amount ? CoinPackage::formatRupiah($package->pricePerCoin()) : '—' }}</span> per Coin.</span>
        </p>
        <p class="admin-hint -mt-3">Tanpa bonus: jumlah Coin yang diterima pemain = angka di atas. Biaya QRIS Midtrans ditanggung kamu, pemain membayar tepat sebesar harga.</p>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="badge" class="admin-label">Label <span class="font-normal normal-case text-iron-500">(opsional)</span></label>
                <input id="badge" name="badge" type="text" value="{{ old('badge', $package->badge) }}" maxlength="30" class="admin-input" placeholder="mis. Terlaris">
                <p class="admin-hint">Paket berlabel dipilih otomatis di halaman top up.</p>
                @error('badge') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="sort_order" class="admin-label">Urutan</label>
                <input id="sort_order" name="sort_order" type="number" min="0" step="1" required value="{{ old('sort_order', $package->sort_order) }}" class="admin-input">
                @error('sort_order') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
            <span>
                <span class="block text-sm font-semibold text-white">Aktif</span>
                <span class="block text-xs text-iron-400">Matikan untuk menyembunyikan paket dari halaman top up.</span>
            </span>
            <input type="checkbox" name="is_active" value="1" class="peer sr-only" @checked(old('is_active', $package->is_active))>
            <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
        </label>
    </section>

    <div class="flex gap-3">
        <a href="{{ route('admin.coin-packages.index') }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
        <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
            <x-icon name="check" /> {{ $submitLabel }}
        </button>
    </div>
</form>
