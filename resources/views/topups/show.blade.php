{{--
    Detail satu top up selama masih menunggu: tombol popup QRIS Midtrans (terbuka otomatis setelah checkout) atau
    QR Tripay langsung di halaman (statusnya dicek berkala). Setelahnya tampil hasilnya. Coin ditambahkan server
    setelah status diverifikasi ke penyedia pembayaran, bukan dari browser.
    @var \App\Models\Player $player
    @var \App\Models\CoinTopUp $topUp
    @var string $snapJsUrl
    @var string|null $clientKey
    @var bool $canBePaid
--}}
@php
    use App\PaymentGateway;
    use App\TopUpStatus;
@endphp

<x-layouts.app :title="'Top Up '.$topUp->code.' — Store EvertaleMC'" active="store">
    <div class="mx-auto max-w-2xl px-4 pt-6 pb-16">
        <nav aria-label="Breadcrumb" class="text-sm">
            <ol class="flex flex-wrap items-center gap-1.5 text-iron-400">
                <li><a href="{{ route('evertalemc.store') }}" class="hover:text-white">Store</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('evertalemc.topups.index') }}" class="hover:text-white">Top Up Coin</a></li>
                <li aria-hidden="true">/</li>
                <li class="font-mono font-semibold text-white" aria-current="page">{{ $topUp->code }}</li>
            </ol>
        </nav>

        @if (session('status'))
            <p class="mt-5 flex items-start gap-2 rounded-xl bg-gold-500/10 px-4 py-3 text-sm text-gold-200" role="status">
                <x-icon name="alert" class="mt-0.5 shrink-0" /> {{ session('status') }}
            </p>
        @endif

        <section class="card relative mt-5 overflow-hidden p-6 text-center sm:p-8">
            <div @class([
                'pointer-events-none absolute top-0 left-1/2 size-72 -translate-x-1/2 -translate-y-1/2 rounded-full blur-3xl',
                'bg-emerald-400/15' => $topUp->status === TopUpStatus::Paid,
                'bg-gold-400/15' => $topUp->status !== TopUpStatus::Paid,
            ])></div>

            <p class="relative text-xs font-bold uppercase tracking-[0.3em] text-iron-400">Top up</p>
            <div class="relative mt-3 flex justify-center">
                <x-coin-price :amount="$topUp->coin_amount" size="lg" />
            </div>
            <p class="relative mt-1 text-2xl font-bold text-white">{{ $topUp->formattedPrice() }}</p>
            <span class="relative mt-3 inline-block rounded-full px-3 py-1 text-xs font-bold {{ $topUp->status->badgeClasses() }}">{{ $topUp->status->label() }}</span>

            @if ($canBePaid && $topUp->gateway === PaymentGateway::Tripay)
                <div class="relative mx-auto mt-6 max-w-xs" data-topup-status-poll="{{ route('evertalemc.topups.status', $topUp) }}" data-topup-status="{{ $topUp->status->value }}">
                    @if ($topUp->qr_url)
                        <div class="rounded-2xl bg-white p-3">
                            <img src="{{ $topUp->qr_url }}" alt="QR code QRIS untuk membayar {{ $topUp->formattedPrice() }}" width="300" height="300" class="mx-auto aspect-square w-full">
                        </div>
                        <p class="mt-3 text-sm text-iron-300">Scan pakai m-banking atau e-wallet yang mendukung QRIS. Halaman ini berubah sendiri setelah pembayaran masuk.</p>
                    @endif
                    <p class="mt-2 text-xs text-iron-400">
                        Bayar sebelum <span class="font-semibold text-white">{{ $topUp->expires_at->format('H:i') }} WIB</span>.
                        Sudah bayar tapi status belum berubah?
                        <a href="{{ route('evertalemc.topups.show', $topUp) }}" class="font-semibold text-gold-300 hover:underline">Cek lagi</a>
                    </p>
                    @if ($topUp->checkout_url)
                        <a href="{{ $topUp->checkout_url }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-gold-300 hover:underline">
                            <x-icon name="external" /> {{ $topUp->qr_url ? 'Buka di halaman pembayaran Tripay' : 'Bayar di halaman Tripay' }}
                        </a>
                    @endif
                </div>
            @elseif ($canBePaid)
                <div class="relative mx-auto mt-6 max-w-sm" data-snap-checkout data-snap-token="{{ $topUp->snap_token }}" @if (session('open_payment')) data-snap-auto-open @endif>
                    <button type="button" data-snap-pay class="btn-block w-full bg-gold-400 py-3 text-ink-950">
                        <x-icon name="coins" /> Bayar dengan QRIS
                    </button>
                    <p class="mt-2 text-xs text-iron-400">
                        Bayar sebelum <span class="font-semibold text-white">{{ $topUp->expires_at->format('H:i') }} WIB</span>.
                        Sudah bayar tapi status belum berubah?
                        <a href="{{ route('evertalemc.topups.show', $topUp) }}" class="font-semibold text-gold-300 hover:underline">Cek lagi</a>
                    </p>
                    <noscript>
                        <a href="{{ $topUp->snap_redirect_url }}" class="mt-3 block text-sm font-semibold text-gold-300 underline">Buka halaman pembayaran</a>
                    </noscript>
                </div>
            @elseif ($topUp->isPending())
                <p class="relative mx-auto mt-6 max-w-sm text-sm text-iron-300">
                    Pembayaran ini sudah tidak bisa dilanjutkan. Kalau belum membayar,
                    <a href="{{ route('evertalemc.topups.index') }}" class="font-semibold text-gold-300 hover:underline">buat top up baru</a>.
                    Kalau sudah membayar, <a href="{{ route('evertalemc.topups.show', $topUp) }}" class="font-semibold text-gold-300 hover:underline">cek lagi</a>.
                </p>
            @endif
        </section>

        @if ($topUp->status === TopUpStatus::Paid)
            <section class="mt-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm text-emerald-200">
                <p class="font-bold text-emerald-300">Pembayaran berhasil! {{ number_format($topUp->coin_amount, 0, ',', '.') }} Coin sudah masuk ke saldo kamu.</p>
                <p class="mt-1">Saldo sekarang: {{ number_format($player->coin_balance, 0, ',', '.') }} Coin.</p>
                <a href="{{ route('evertalemc.store') }}" class="btn-block mt-3 bg-emerald-500 text-sm text-ink-950">
                    <x-icon name="basket" /> Belanja di store
                </a>
            </section>
        @elseif (in_array($topUp->status, [TopUpStatus::Expired, TopUpStatus::Failed], true))
            <section class="mt-4 rounded-xl border border-white/10 bg-white/5 p-4 text-sm text-iron-300">
                <p class="font-bold text-white">{{ $topUp->status === TopUpStatus::Expired ? 'Batas waktu pembayaran sudah lewat.' : 'Pembayaran tidak berhasil.' }}</p>
                <p class="mt-1">Tidak ada saldo yang terpotong. Kalau kamu sudah terlanjur membayar, hubungi admin dengan menyertakan kode <span class="font-mono font-semibold text-gold-300">{{ $topUp->code }}</span>.</p>
                <a href="{{ route('evertalemc.topups.index') }}" class="btn-block mt-3 bg-gold-400 text-sm text-ink-950">
                    <x-icon name="coins" /> Top up lagi
                </a>
            </section>
        @elseif ($topUp->status === TopUpStatus::Reversed)
            <section class="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-sm text-red-200">
                <p class="font-bold text-red-300">Pembayaran dibatalkan oleh penyedia pembayaran, Coin dari top up ini ditarik kembali.</p>
                <p class="mt-1">Hubungi admin dengan kode <span class="font-mono font-semibold">{{ $topUp->code }}</span> bila ada pertanyaan.</p>
            </section>
        @endif

        <section class="card mt-4 p-5 sm:p-6" aria-labelledby="detail-heading">
            <h2 id="detail-heading" class="font-display text-xl text-white">Rincian</h2>
            <dl class="mt-3 divide-y divide-white/5 text-sm">
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Kode</dt>
                    <dd class="font-mono text-white">{{ $topUp->code }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Paket</dt>
                    <dd class="text-right text-white">{{ $topUp->package_name }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Akun</dt>
                    <dd class="text-right text-white">{{ $player->name }} <span class="text-iron-400">· {{ $player->editionLabel() }}</span></dd>
                </div>
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Metode</dt>
                    <dd class="text-right text-white">QRIS</dd>
                </div>
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Dibuat</dt>
                    <dd class="text-right text-white">{{ $topUp->created_at->format('d M Y, H:i') }}</dd>
                </div>
                @if ($topUp->paid_at)
                    <div class="flex justify-between gap-4 py-2.5">
                        <dt class="text-iron-400">Dibayar</dt>
                        <dd class="text-right text-white">{{ $topUp->paid_at->format('d M Y, H:i') }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        <a href="{{ route('evertalemc.topups.index') }}" class="mt-6 inline-flex items-center gap-2 text-sm font-semibold text-gold-300 hover:text-gold-200">
            Kembali ke Top Up Coin <x-icon name="arrow-right" />
        </a>
    </div>

    @if ($canBePaid && $topUp->gateway === PaymentGateway::Midtrans && $clientKey)
        <script src="{{ $snapJsUrl }}" data-client-key="{{ $clientKey }}"></script>
    @endif
</x-layouts.app>
