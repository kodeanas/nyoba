{{--
    Detail satu pesanan pemain: kode (untuk dikirim ke WhatsApp admin), status, dan isian custom.
    @var \App\Models\Player $player
    @var \App\Models\Order $order
--}}
@php
    use App\CustomFieldType;
    use App\FulfillmentMode;
    use App\OrderStatus;

    $needsWhatsapp = $order->isPending() && $order->fulfillment_mode === FulfillmentMode::Manual;
    $whatsappUrl = $needsWhatsapp ? $order->whatsappUrl() : null;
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

        {{-- Baru saja dibayar: pop up sukses (resources/js/app.js → data-alert-dialog). --}}
        @if (session('status'))
            <p class="sr-only" role="status" data-alert-dialog="{{ session('status') }}" data-alert-title="Pembayaran berhasil!" data-alert-icon="success">
                Pembayaran berhasil! {{ session('status') }}
            </p>
        @endif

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
                <p class="font-bold text-red-300">Pesanan ditolak — {{ $order->price_coins }} Coin sudah dikembalikan ke saldo kamu.</p>
                @if ($order->admin_note)
                    <p class="mt-1">Alasan: {{ $order->admin_note }}</p>
                @endif
            </section>
        @elseif ($order->status === OrderStatus::Completed)
            <section class="mt-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm text-emerald-200">
                <p class="font-bold text-emerald-300">Pesanan selesai{{ $order->processed_at ? ' pada '.$order->processed_at->format('d M Y, H:i') : '' }}. Kode ini sudah terpakai.</p>
                @if ($order->admin_note)
                    <p class="mt-1">Catatan admin: {{ $order->admin_note }}</p>
                @endif
            </section>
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
                        <dd class="text-right text-white">{{ $order->credit_label }} <span class="text-emerald-400">· −{{ number_format($order->upgrade_credit_coins, 0, ',', '.') }} Coin</span></dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Akun</dt>
                    <dd class="text-right text-white">{{ $player->name }} <span class="text-iron-400">· {{ $player->editionLabel() }}</span></dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-iron-400">Dibayar</dt>
                    <dd><x-coin-price :amount="$order->price_coins" size="sm" /></dd>
                </div>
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
</x-layouts.app>
