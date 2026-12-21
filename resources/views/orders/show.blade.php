{{--
    Detail satu pesanan pemain. Selama belum dibayar: QR QRIS (popup Midtrans Snap, atau QR Tripay langsung di halaman
    yang statusnya dicek berkala). Setelah lunas: kode (untuk dikirim ke WhatsApp admin), status pengiriman, isian custom.
    Pesanan diproses server setelah status lunas diverifikasi ke penyedia pembayaran, bukan dari browser.
    @var \App\Models\Player $player
    @var \App\Models\Order $order
    @var bool $canBePaid
    @var string $snapJsUrl
    @var string|null $clientKey
--}}
@php
    use App\CustomFieldType;
    use App\FulfillmentMode;
    use App\OrderStatus;
    use App\PaymentGateway;

    $needsWhatsapp = $order->isPending() && $order->fulfillment_mode === FulfillmentMode::Manual;
    $whatsappUrl = $needsWhatsapp ? $order->whatsappUrl() : null;
    $supportWhatsappUrl = $order->supportWhatsappUrl();
@endphp

<x-layouts.app :title="'Pesanan '.$order->code.' — Store EvertaleMC'" active="store">
    <div class="mx-auto max-w-3xl px-4 pt-6 pb-16">
        <nav aria-label="Breadcrumb" class="text-sm">
            <ol class="flex flex-wrap items-center gap-1.5 text-iron-400">
                <li><a href="{{ route('evertalemc.store') }}" class="hover:text-white">Store</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('evertalemc.orders.index') }}" class="hover:text-white">Pesanan saya</a></li>
                <li aria-hidden="true">/</li>
                <li class="font-mono font-semibold text-white" aria-current="page">{{ $order->code }}</li>
            </ol>
        </nav>

        @if (session('status'))
            <p class="mt-5 flex items-start gap-2 rounded-xl bg-gold-500/10 px-4 py-3 text-sm text-gold-200" role="status">
                <x-icon name="alert" class="mt-0.5 shrink-0" /> {{ session('status') }}
            </p>
        @endif
        @if (session('error'))
            <p class="mt-5 flex items-start gap-2 rounded-xl bg-red-500/10 px-4 py-3 text-sm text-red-300" role="alert">
                <x-icon name="alert" class="mt-0.5 shrink-0" /> {{ session('error') }}
            </p>
        @endif

        {{-- Pembayaran QRIS (selama belum dibayar) --}}
        @if ($order->isAwaitingPayment())
            <section class="card relative mt-5 overflow-hidden p-6 text-center sm:p-8">
                <div class="pointer-events-none absolute top-0 left-1/2 size-72 -translate-x-1/2 -translate-y-1/2 rounded-full bg-gold-400/15 blur-3xl"></div>
                <p class="relative text-xs font-bold uppercase tracking-[0.3em] text-iron-400">Total bayar</p>
                <p class="relative mt-2 font-display text-4xl text-white sm:text-5xl">{{ $order->formattedPrice() }}</p>
                <p class="relative mt-1 text-sm text-iron-300">{{ $order->product_name }}</p>

                @if ($canBePaid && $order->gateway === PaymentGateway::Tripay)
                    <div class="relative mx-auto mt-6 max-w-xs" data-payment-status-poll="{{ route('evertalemc.orders.status', $order) }}" data-payment-status="{{ $order->status->value }}">
                        @if ($order->qr_url)
                            <div class="rounded-2xl bg-white p-3">
                                <img src="{{ $order->qr_url }}" alt="QR code QRIS untuk membayar {{ $order->formattedPrice() }}" width="300" height="300" class="mx-auto aspect-square w-full">
                            </div>
                            <p class="mt-3 text-sm text-iron-300">Scan pakai m-banking atau e-wallet yang mendukung QRIS. Halaman ini berubah sendiri setelah pembayaran masuk.</p>
                        @endif
                        <p class="mt-2 text-xs text-iron-400">
                            Bayar sebelum <span class="font-semibold text-white">{{ $order->expires_at->format('H:i') }} WIB</span>.
                            Sudah bayar tapi status belum berubah?
                            <a href="{{ route('evertalemc.orders.show', $order) }}" class="font-semibold text-gold-300 hover:underline">Cek lagi</a>
                        </p>
                        @if ($order->checkout_url)
                            <a href="{{ $order->checkout_url }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-gold-300 hover:underline">
                                <x-icon name="external" /> {{ $order->qr_url ? 'Buka di halaman pembayaran Tripay' : 'Bayar di halaman Tripay' }}
                            </a>
                        @endif
                    </div>
                @elseif ($canBePaid)
                    <div class="relative mx-auto mt-6 max-w-sm" data-snap-checkout data-snap-token="{{ $order->snap_token }}" @if (session('open_payment')) data-snap-auto-open @endif>
                        <button type="button" data-snap-pay class="btn-block w-full bg-gold-400 py-3 text-ink-950">
                            <x-icon name="cart" /> Bayar dengan QRIS
                        </button>
                        <p class="mt-2 text-xs text-iron-400">
                            Bayar sebelum <span class="font-semibold text-white">{{ $order->expires_at->format('H:i') }} WIB</span>.
                            Sudah bayar tapi status belum berubah?
                            <a href="{{ route('evertalemc.orders.show', $order) }}" class="font-semibold text-gold-300 hover:underline">Cek lagi</a>
                        </p>
                        <noscript>
                            <a href="{{ $order->snap_redirect_url }}" class="mt-3 block text-sm font-semibold text-gold-300 underline">Buka halaman pembayaran</a>
                        </noscript>
                    </div>
                @else
                    <p class="relative mx-auto mt-6 max-w-sm text-sm text-iron-300">
                        Pembayaran ini sudah tidak bisa dilanjutkan. Kalau belum membayar,
                        <a href="{{ route('evertalemc.store') }}" class="font-semibold text-gold-300 hover:underline">beli lagi dari store</a>.
                        Kalau sudah membayar, <a href="{{ route('evertalemc.orders.show', $order) }}" class="font-semibold text-gold-300 hover:underline">cek lagi</a>.
                    </p>
                @endif
            </section>
        @else
        {{-- Kode pesanan --}}
        <section class="card relative mt-5 overflow-hidden p-6 text-center sm:p-8">
            <div class="pointer-events-none absolute top-0 left-1/2 size-72 -translate-x-1/2 -translate-y-1/2 rounded-full bg-gold-400/15 blur-3xl"></div>
            <p class="relative text-xs font-bold uppercase tracking-[0.3em] text-iron-400">Kode pesanan</p>
            <p class="relative mt-2 font-mono text-4xl font-bold tracking-wider text-gold-300 sm:text-5xl">{{ $order->code }}</p>
            <div class="relative mt-4 flex flex-wrap items-center justify-center gap-2">
                <span class="rounded-full px-3 py-1 text-xs font-bold {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
                <button type="button" data-copy="{{ $order->code }}"
                    class="inline-flex items-center gap-1.5 rounded-full bg-white/5 px-3 py-1 text-xs font-semibold text-iron-200 transition hover:bg-white/10">
                    <x-icon name="copy" class="size-3.5" /> <span data-copy-label>Salin kode</span>
                </button>
            </div>

            @if ($needsWhatsapp)
                <div class="relative mx-auto mt-6 max-w-md">
                    @if ($whatsappUrl)
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="btn-block w-full bg-emerald-500 py-3 text-ink-950">
                            <x-icon name="message" /> Kirim ke WhatsApp Admin
                        </a>
                        <p class="mt-2 text-xs text-iron-400">Pesan sudah terisi kode & permintaanmu. Tinggal tekan kirim.</p>
                    @else
                        <p class="rounded-lg bg-gold-500/10 px-3 py-2 text-sm text-gold-200">
                            Nomor WhatsApp admin belum tersedia. Simpan kode ini dan kirim ke admin lewat Discord.
                        </p>
                    @endif
                </div>
            @endif
        </section>
        @endif

        @if ($order->delivery && $order->isPending())
            <section @class([
                'mt-4 rounded-xl border p-4 text-sm',
                'border-red-500/30 bg-red-500/10 text-red-200' => $order->delivery->status === \App\DeliveryStatus::Failed,
                'border-gold-400/30 bg-gold-400/10 text-gold-100' => $order->delivery->status !== \App\DeliveryStatus::Failed,
            ])>
                <p class="font-bold">{{ $order->delivery->status->label() }}</p>
                <p class="mt-1">
                    {{ $order->delivery->status->playerMessage() }}
                    @if ($order->delivery->requires_online && $order->delivery->status === \App\DeliveryStatus::Waiting)
                        Item ini hanya bisa masuk saat kamu sedang online di server.
                    @endif
                </p>
            </section>
        @endif

        @if ($order->status === OrderStatus::Rejected)
            <section class="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-sm text-red-200">
                <p class="font-bold text-red-300">Pesanan ditolak. Admin akan mengembalikan {{ $order->formattedPrice() }} ke kamu secara manual. Hubungi admin dengan kode {{ $order->code }} kalau belum diterima.</p>
                @if ($order->admin_note)
                    <p class="mt-1">Alasan: {{ $order->admin_note }}</p>
                @endif
            </section>
        @elseif ($order->status === OrderStatus::Cancelled)
            <section class="mt-4 rounded-xl border border-white/10 bg-white/5 p-4 text-sm text-iron-300">
                <p class="font-bold text-white">Pesanan dibatalkan karena tidak dibayar sampai batas waktu.</p>
                <p class="mt-1">Tidak ada uang yang terpotong. Kalau kamu sudah terlanjur membayar, hubungi admin dengan kode <span class="font-mono font-semibold text-gold-300">{{ $order->code }}</span>.</p>
                <a href="{{ route('evertalemc.store') }}" class="btn-block mt-3 bg-gold-400 text-sm text-ink-950"><x-icon name="basket" /> Kembali ke store</a>
            </section>
        @elseif ($order->status === OrderStatus::Completed)
            <section class="mt-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm text-emerald-200">
                <p class="font-bold text-emerald-300">Pesanan selesai{{ $order->processed_at ? ' pada '.$order->processed_at->format('d M Y, H:i') : '' }}. Kode ini sudah terpakai.</p>
                @if ($order->admin_note)
                    <p class="mt-1">Catatan admin: {{ $order->admin_note }}</p>
                @endif
            </section>
        @endif

        @if ($supportWhatsappUrl)
            <a href="{{ $supportWhatsappUrl }}" target="_blank" rel="noopener"
                class="group mt-4 flex items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-sm transition hover:border-emerald-400/40 hover:bg-emerald-500/10">
                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-emerald-500/15 text-emerald-300">
                    <x-icon name="message" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-white">Bingung atau ada kendala?</span>
                    <span class="block text-iron-300">Chat admin di WhatsApp <span class="font-mono font-semibold text-emerald-300">{{ \App\Models\Order::supportWhatsappNumber() }}</span>. Kode pesanan sudah terisi otomatis.</span>
                </span>
                <x-icon name="arrow-right" class="shrink-0 text-iron-400 transition group-hover:translate-x-0.5 group-hover:text-emerald-300" />
            </a>
        @endif

        {{-- Rincian --}}
        <section class="card mt-4 p-5 sm:p-6" aria-labelledby="detail-heading">
            <h2 id="detail-heading" class="font-display text-xl text-white">Rincian</h2>
            <dl class="mt-3 divide-y divide-white/5 text-sm">
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Produk</dt>
                    <dd class="text-right text-white">{{ $order->product_name }} <span class="text-iron-400">· {{ $order->category_name }}</span></dd>
                </div>
                @if ($order->credit_label)
                    <div class="flex justify-between gap-4 py-2.5">
                        <dt class="text-iron-400">Potongan</dt>
                        <dd class="text-right text-white">{{ $order->credit_label }} <span class="text-emerald-400">· −{{ \App\Rupiah::format((int) $order->upgrade_credit) }}</span></dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Akun</dt>
                    <dd class="text-right text-white">{{ $player->name }} <span class="text-iron-400">· {{ $player->editionLabel() }}</span></dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">{{ $order->paid_at ? 'Dibayar' : 'Harga' }}</dt>
                    <dd><x-price :amount="$order->price" size="sm" /></dd>
                </div>
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Metode</dt>
                    <dd class="text-right text-white">{{ $order->price > 0 ? 'QRIS' : 'Gratis' }}</dd>
                </div>
                @if ($order->paid_at)
                    <div class="flex justify-between gap-4 py-2.5">
                        <dt class="text-iron-400">Waktu bayar</dt>
                        <dd class="text-right text-white">{{ $order->paid_at->format('d M Y, H:i') }}</dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Waktu</dt>
                    <dd class="text-right text-white">{{ $order->created_at->format('d M Y, H:i') }}</dd>
                </div>
                @foreach ($order->custom_inputs ?? [] as $input)
                    <div class="flex justify-between gap-4 py-2.5">
                        <dt class="shrink-0 text-iron-400">{{ $input['label'] }}</dt>
                        <dd class="flex min-w-0 items-center justify-end gap-2 text-right whitespace-pre-line break-words text-white">
                            @if ($input['type'] === CustomFieldType::Color->value)
                                <span class="size-4 shrink-0 rounded ring-1 ring-white/20" style="background: {{ $input['value'] }}"></span>
                                <span class="font-mono">{{ $input['value'] }}</span>
                            @else
                                {{ $input['value'] }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <a href="{{ route('evertalemc.orders.index') }}" class="mt-6 inline-flex items-center gap-2 text-sm font-semibold text-gold-300 hover:text-gold-200">
            Lihat semua pesanan <x-icon name="arrow-right" />
        </a>
    </div>

    @if ($canBePaid && $order->gateway === PaymentGateway::Midtrans && $clientKey)
        <script src="{{ $snapJsUrl }}" data-client-key="{{ $clientKey }}"></script>
    @endif
</x-layouts.app>
