{{--
    Top Up Coin: pilih paket (diatur admin) atau ketik jumlah Coin sendiri → bayar QRIS lewat popup Midtrans.
    @var \App\Models\Player $player
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\CoinPackage> $packages
    @var \App\CustomCoinTopUp $customTopUp
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\CoinTopUp> $topUps
    @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\CoinTransaction> $coinTransactions  10 per halaman, bisa dicari
    @var string $transactionSearch
    @var bool $paymentAvailable
--}}
@php
    use App\Http\Controllers\TopUpController;
    use App\Models\CoinPackage;

    $hasCustomTopUp = $customTopUp->isAvailable();
    $selectedChoice = (string) old('coin_package_id', $packages->firstWhere('badge')?->id ?? $packages->first()?->id ?? TopUpController::CUSTOM_CHOICE);
    $customCoins = (int) old('custom_coins', $customTopUp->minCoins());
@endphp

<x-layouts.app title="Top Up Coin — Store EvertaleMC" active="store">
    <div class="mx-auto max-w-4xl px-4 pt-6 pb-16">
        <nav aria-label="Breadcrumb" class="text-sm">
            <ol class="flex flex-wrap items-center gap-1.5 text-iron-400">
                <li><a href="{{ route('evertalemc.store') }}" class="hover:text-white">Store</a></li>
                <li aria-hidden="true">/</li>
                <li class="font-semibold text-white" aria-current="page">Top Up Coin</li>
            </ol>
        </nav>

        <div class="mt-5">
            <h1 class="font-display text-3xl text-gold-gradient sm:text-4xl">Top Up Coin</h1>
            <p class="mt-1 text-sm text-iron-400">Coin berlaku di semua server Evertale.</p>
        </div>

        {{-- Akun penerima Coin + saldonya: dibuat menonjol supaya pemain yakin top up masuk ke akun yang benar. --}}
        <div class="card mt-4 flex flex-col gap-4 border-gold-500/25 p-4 sm:flex-row sm:items-center sm:p-5">
            <div class="flex min-w-0 flex-1 items-center gap-4">
                <img src="https://mc-heads.net/avatar/{{ $player->name }}/96" alt="" width="56" height="56"
                    class="size-14 shrink-0 rounded-lg bg-ink-700 ring-2 ring-gold-400/60 [image-rendering:pixelated]" loading="lazy">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-iron-400">Coin masuk ke akun</p>
                    <p class="truncate font-display text-2xl text-white">{{ $player->name }}</p>
                    <span class="mt-0.5 inline-flex items-center rounded-full bg-white/8 px-2 py-0.5 text-xs font-semibold text-iron-200">{{ $player->editionLabel() }}</span>
                </div>
            </div>
            <div class="flex items-center justify-between gap-4 border-t border-white/8 pt-4 sm:border-t-0 sm:border-l sm:pt-0 sm:pl-5">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-iron-400">Saldo kamu</p>
                    <x-coin-price :amount="$player->coin_balance" />
                </div>
                <button type="submit" form="leave-store"
                    class="flex h-9 items-center gap-1.5 rounded-lg bg-white/5 px-3 text-xs font-semibold text-iron-200 transition hover:bg-white/10 hover:text-white">
                    <x-icon name="logout" /> Ganti akun
                </button>
            </div>
        </div>
        <form id="leave-store" method="POST" action="{{ route('evertalemc.store.leave') }}" class="hidden">
            @csrf
            @method('DELETE')
        </form>

        @if (session('error'))
            <p class="sr-only" role="alert" data-alert-dialog="{{ session('error') }}" data-alert-title="Top up gagal">{{ session('error') }}</p>
        @endif

        @if ($packages->isEmpty() && ! $hasCustomTopUp)
            <div class="card mt-6 grid place-items-center px-6 py-14 text-center">
                <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                    <x-icon name="coins" class="size-7" />
                </span>
                <h2 class="mt-4 font-display text-xl text-white">Paket Coin belum tersedia</h2>
                <p class="mt-1 text-sm text-iron-400">Coba lagi nanti, ya.</p>
            </div>
        @else
            <form method="POST" action="{{ route('evertalemc.topups.store') }}" class="mt-6">
                @csrf

                <fieldset>
                    <legend class="text-sm font-bold text-white">{{ $packages->isEmpty() ? 'Jumlah Coin' : 'Pilih paket' }}</legend>
                    <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                        @foreach ($packages as $package)
                            <label class="relative cursor-pointer">
                                <input type="radio" name="coin_package_id" value="{{ $package->id }}" class="peer sr-only" @checked($selectedChoice === (string) $package->id) required>
                                <span class="flex h-full flex-col items-center rounded-2xl border-2 border-white/8 bg-ink-900/80 px-3 pt-6 pb-4 text-center transition hover:border-gold-500/40 peer-checked:border-gold-400 peer-checked:bg-gold-900/30 peer-checked:shadow-[0_0_30px_rgb(242_193_78/0.15)] peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300">
                                    <span class="grid size-12 place-items-center rounded-full border-4 border-gold-600 bg-gold-400 font-display text-lg text-gold-800 shadow-[inset_0_-4px_0_rgb(0_0_0/0.2)]" aria-hidden="true">C</span>
                                    <span class="mt-3 font-display text-2xl text-gold-300 sm:text-3xl">{{ number_format($package->coin_amount, 0, ',', '.') }}</span>
                                    <span class="text-xs font-semibold uppercase tracking-widest text-iron-400">Coin</span>
                                    <span class="mt-1 text-xs text-iron-500">{{ $package->name }}</span>
                                    <span class="mt-3 w-full border-t border-white/8 pt-3 text-base font-bold text-white">{{ CoinPackage::formatRupiah($package->price) }}</span>
                                </span>
                                @if ($package->badge)
                                    <span class="absolute -top-2.5 left-1/2 -translate-x-1/2 rounded-full bg-gold-400 px-2.5 py-0.5 text-[10px] font-black whitespace-nowrap uppercase text-ink-950">{{ $package->badge }}</span>
                                @endif
                                <span class="absolute top-2 right-2 hidden size-5 place-items-center rounded-full bg-gold-400 text-ink-950 peer-checked:grid" aria-hidden="true">
                                    <x-icon name="check" class="size-3.5" />
                                </span>
                            </label>
                        @endforeach

                        {{-- Jumlah lain: kartu seukuran paket; pemain mengetik jumlah Coin, total Rupiah dihitung langsung (kurs tetap). --}}
                        @if ($hasCustomTopUp)
                            <div class="relative" data-custom-topup data-price-per-coin="{{ \App\CustomCoinTopUp::PRICE_PER_COIN }}" data-min-coins="{{ $customTopUp->minCoins() }}" data-max-coins="{{ $customTopUp->maxCoins() }}">
                                <input type="radio" id="custom-topup" name="coin_package_id" value="{{ TopUpController::CUSTOM_CHOICE }}" class="peer sr-only" @checked($selectedChoice === TopUpController::CUSTOM_CHOICE) data-custom-topup-choice>
                                <div class="flex h-full flex-col items-center rounded-2xl border-2 border-dashed border-white/15 bg-ink-900/80 px-3 pt-6 pb-4 text-center transition hover:border-gold-500/40 peer-checked:border-solid peer-checked:border-gold-400 peer-checked:bg-gold-900/30 peer-checked:shadow-[0_0_30px_rgb(242_193_78/0.15)] peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300">
                                    <label for="custom-topup" class="grid size-12 cursor-pointer place-items-center rounded-full border-4 border-dashed border-gold-600 text-gold-300" aria-hidden="true">
                                        <x-icon name="pencil" class="size-5" />
                                    </label>
                                    <label for="custom_coins" class="sr-only">Jumlah Coin (jumlah lain)</label>
                                    <input id="custom_coins" name="custom_coins" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" maxlength="{{ strlen((string) $customTopUp->maxCoins()) }}" value="{{ $customCoins }}"
                                        class="mt-3 w-full max-w-32 rounded-lg border-2 border-gold-500/40 bg-ink-950 px-2 py-1 text-center font-display text-2xl text-gold-300 [appearance:textfield] focus:border-gold-400 focus:outline-none sm:text-3xl [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                        data-custom-topup-coins @error('custom_coins') aria-invalid="true" @enderror>
                                    <span class="mt-1 text-xs font-semibold uppercase tracking-widest text-iron-400">Coin</span>
                                    <label for="custom-topup" class="mt-1 cursor-pointer text-xs text-iron-500">
                                        Jumlah lain · {{ number_format($customTopUp->minCoins(), 0, ',', '.') }}–{{ number_format($customTopUp->maxCoins(), 0, ',', '.') }}
                                    </label>
                                    <span class="mt-3 w-full truncate border-t border-white/8 pt-3 text-base font-bold text-white" data-custom-topup-total>{{ CoinPackage::formatRupiah($customTopUp->priceFor(max($customCoins, 0))) }}</span>
                                </div>
                                <span class="absolute top-2 right-2 hidden size-5 place-items-center rounded-full bg-gold-400 text-ink-950 peer-checked:grid" aria-hidden="true">
                                    <x-icon name="check" class="size-3.5" />
                                </span>
                            </div>
                        @endif
                    </div>
                    @if ($hasCustomTopUp)
                        <p class="mt-3 text-xs text-iron-400">
                            Jumlah lain: 1 Coin = {{ CoinPackage::formatRupiah(\App\CustomCoinTopUp::PRICE_PER_COIN) }}, min. {{ number_format($customTopUp->minCoins(), 0, ',', '.') }} · maks. {{ number_format($customTopUp->maxCoins(), 0, ',', '.') }} Coin.
                        </p>
                    @endif
                    {{-- Error validasi tampil sebagai pop up (resources/js/app.js → data-alert-dialog); teks tetap ada untuk pembaca layar. --}}
                    @foreach (['coin_package_id' => 'Paket belum dipilih', 'custom_coins' => 'Jumlah Coin belum sesuai'] as $field => $errorTitle)
                        @error($field)
                            <p class="sr-only" role="alert" data-alert-dialog="{{ $message }}" data-alert-title="{{ $errorTitle }}">{{ $message }}</p>
                        @enderror
                    @endforeach
                </fieldset>

                <div class="card mt-5 flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5">
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <span class="grid h-11 shrink-0 place-items-center rounded-lg bg-white px-2.5 font-black tracking-tight text-ink-950">QRIS</span>
                        <div class="min-w-0">
                            <p class="font-semibold text-white">Bayar pakai QRIS</p>
                            <p class="text-xs text-iron-400">Scan dari GoPay, OVO, DANA, ShopeePay, LinkAja, atau m-banking apa pun. Coin masuk otomatis setelah pembayaran terkonfirmasi.</p>
                        </div>
                    </div>
                    @if ($paymentAvailable)
                        <button type="submit" class="btn-block shrink-0 bg-gold-400 px-6 py-3 text-ink-950">
                            <x-icon name="coins" /> Bayar sekarang
                        </button>
                    @else
                        <p class="shrink-0 rounded-lg bg-gold-500/10 px-3 py-2 text-sm text-gold-200">Top up sedang tidak tersedia.</p>
                    @endif
                </div>

                <p class="mt-3 text-xs text-iron-500">
                    Pastikan nickname <span class="font-semibold text-iron-300">{{ $player->name }}</span> sudah benar — Coin masuk ke akun ini.
                    <button type="submit" form="leave-store" class="font-semibold text-gold-300 underline-offset-2 hover:underline">Ganti akun</button>
                </p>
            </form>
        @endif

        <div class="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2">
            {{-- Riwayat top up --}}
            <section class="min-w-0" aria-labelledby="riwayat-topup">
                <h2 id="riwayat-topup" class="font-display text-xl text-white">Riwayat top up</h2>
                @if ($topUps->isEmpty())
                    <p class="card mt-3 px-4 py-6 text-center text-sm text-iron-400">Belum ada top up.</p>
                @else
                    <ul class="mt-3 space-y-2">
                        @foreach ($topUps as $topUp)
                            <li>
                                <a href="{{ route('evertalemc.topups.show', $topUp) }}" class="card flex items-center gap-3 p-3 transition hover:border-white/20">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="truncate font-mono text-xs font-bold text-gold-300">{{ $topUp->code }}</span>
                                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $topUp->status->badgeClasses() }}">{{ $topUp->status->shortLabel() }}</span>
                                        </div>
                                        <p class="mt-0.5 truncate text-xs text-iron-500">{{ $topUp->created_at->format('d M Y, H:i') }} · {{ $topUp->formattedPrice() }}</p>
                                    </div>
                                    <x-coin-price :amount="$topUp->coin_amount" size="sm" class="shrink-0" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Mutasi saldo --}}
            <section class="min-w-0" aria-labelledby="mutasi-coin">
                <h2 id="mutasi-coin" class="scroll-mt-6 font-display text-xl text-white">Mutasi Coin</h2>

                <form method="GET" action="{{ route('evertalemc.topups.index') }}#mutasi-coin" class="mt-3 flex gap-2" role="search">
                    <label for="cari_mutasi" class="sr-only">Cari mutasi</label>
                    <input id="cari_mutasi" name="cari_mutasi" type="search" value="{{ $transactionSearch }}" maxlength="60" placeholder="Cari, mis. Noctis atau EVT-…"
                        class="min-w-0 flex-1 rounded-lg border border-white/10 bg-ink-950 px-3 py-2 text-sm text-white placeholder:text-iron-500 focus:border-gold-400 focus:outline-none">
                    <button type="submit" class="rounded-lg bg-white/5 px-3 text-sm font-semibold text-iron-100 transition hover:bg-white/10">Cari</button>
                    @if ($transactionSearch !== '')
                        <a href="{{ route('evertalemc.topups.index') }}#mutasi-coin" class="grid place-items-center rounded-lg px-2 text-iron-400 hover:text-white" aria-label="Hapus pencarian" title="Hapus pencarian"><x-icon name="x" /></a>
                    @endif
                </form>

                @if ($coinTransactions->isEmpty())
                    <p class="card mt-3 px-4 py-6 text-center text-sm text-iron-400">
                        {{ $transactionSearch !== '' ? "Tidak ada mutasi yang cocok dengan \"{$transactionSearch}\"." : 'Belum ada mutasi saldo.' }}
                    </p>
                @else
                    <ul class="card mt-3 divide-y divide-white/5">
                        @foreach ($coinTransactions as $transaction)
                            <li class="flex items-center gap-3 px-4 py-3">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm text-white">{{ $transaction->description }}</p>
                                    <p class="text-xs text-iron-500">{{ $transaction->created_at->format('d M Y, H:i') }} · saldo {{ number_format($transaction->balance_after, 0, ',', '.') }}</p>
                                </div>
                                <span @class(['shrink-0 font-bold tabular-nums', 'text-emerald-400' => $transaction->amount > 0, 'text-red-300' => $transaction->amount < 0])>
                                    {{ $transaction->amount > 0 ? '+' : '−' }}{{ number_format(abs($transaction->amount), 0, ',', '.') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($coinTransactions->hasPages())
                        <div class="mt-3">{{ $coinTransactions->onEachSide(1)->links() }}</div>
                    @endif
                @endif
            </section>
        </div>
    </div>
</x-layouts.app>
