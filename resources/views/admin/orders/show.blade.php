{{--
    Detail pesanan + aksi admin: tandai selesai (kode terpakai) atau tolak (Coin dikembalikan).
    @var \App\Models\Order $order
--}}
@php
    use App\CustomFieldType;
    use App\DeliveryStatus;
    use App\FulfillmentMode;

    $delivery = $order->delivery;

    /** Pesanan lama (sebelum pengiriman otomatis ada) tidak punya data pengiriman: tampilkan command dari produk. */
    $deliveryCommands = $delivery?->commands ?? ($order->fulfillment_mode === FulfillmentMode::Automatic
        ? array_map(fn (string $command): string => str_replace('{player}', $order->player->name, $command), $order->product?->delivery_commands ?? [])
        : []);
    $hasOpenDelivery = $delivery !== null && in_array($delivery->status, [DeliveryStatus::Waiting, DeliveryStatus::Sent, DeliveryStatus::Failed], true);
@endphp

<x-layouts.admin :title="'Pesanan '.$order->code" active="orders" :description="$order->product_name.' · '.$order->category_name">
    <x-slot:actions>
        <a href="{{ route('admin.orders.index', ['status' => $order->status->value]) }}" class="inline-flex items-center gap-2 rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">
            Kembali ke daftar
        </a>
    </x-slot:actions>

    <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-6">
            <section class="card p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-iron-400">Kode pesanan</p>
                        <p class="font-mono text-3xl font-bold text-gold-300">{{ $order->code }}</p>
                    </div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
                </div>

                <dl class="mt-6 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Pemain</dt>
                        <dd class="mt-1 flex items-center gap-2 text-white">
                            <img src="https://mc-heads.net/avatar/{{ $order->player->name }}/32" alt="" class="size-6 rounded [image-rendering:pixelated]">
                            <span class="font-semibold">{{ $order->player->name }}</span>
                            <span class="text-iron-400">· {{ $order->player->editionLabel() }}</span>
                        </dd>
                        @if ($order->player->minecraft_uuid)
                            <dd class="mt-1 font-mono text-xs text-iron-500">{{ $order->player->minecraft_uuid }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Produk</dt>
                        <dd class="mt-1 text-white">{{ $order->product_name }} <span class="text-iron-400">· {{ $order->category_name }}</span></dd>
                        @if ($order->upgrade_from_name)
                            <dd class="mt-0.5 text-xs text-gold-200">Upgrade dari {{ $order->upgrade_from_name }} · potongan {{ number_format($order->upgrade_credit_coins, 0, ',', '.') }} Coin</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Dibayar</dt>
                        <dd class="mt-1"><x-coin-price :amount="$order->price_coins" size="sm" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Waktu</dt>
                        <dd class="mt-1 text-white">{{ $order->created_at->format('d M Y, H:i') }} <span class="text-iron-400">({{ $order->created_at->diffForHumans() }})</span></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Pengiriman</dt>
                        <dd class="mt-1 text-white">{{ $order->fulfillment_mode->label() }}</dd>
                    </div>
                    @if ($order->processed_at)
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Diproses</dt>
                            <dd class="mt-1 text-white">{{ $order->processed_at->format('d M Y, H:i') }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($order->admin_note)
                    <p class="mt-5 rounded-lg bg-white/5 px-4 py-3 text-sm text-iron-200"><span class="font-semibold text-white">Catatan admin:</span> {{ $order->admin_note }}</p>
                @endif
            </section>

            @if (! empty($order->custom_inputs))
                <section class="card p-5 sm:p-6">
                    <h2 class="font-display text-xl text-white">Isian pemain</h2>
                    <dl class="mt-4 divide-y divide-white/5">
                        @foreach ($order->custom_inputs as $input)
                            <div class="grid gap-1 py-3 sm:grid-cols-[12rem_1fr]">
                                <dt class="text-sm text-iron-400">{{ $input['label'] }}</dt>
                                <dd class="flex items-center gap-2 text-sm whitespace-pre-line text-white">
                                    @if ($input['type'] === CustomFieldType::Color->value)
                                        <span class="size-5 rounded ring-1 ring-white/20" style="background: {{ $input['value'] }}"></span>
                                        <span class="font-mono">{{ $input['value'] }}</span>
                                    @else
                                        {{ $input['value'] }}
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif

            @if ($deliveryCommands !== [])
                <section class="card p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-display text-xl text-white">Pengiriman otomatis</h2>
                        @if ($delivery)
                            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $delivery->status->badgeClasses() }}">{{ $delivery->status->label() }}</span>
                        @endif
                    </div>

                    @if ($delivery === null)
                        <p class="mt-1 text-sm text-iron-400">Pesanan ini dibuat sebelum pengiriman otomatis aktif. Jalankan command di bawah lewat console lalu tandai selesai.</p>
                    @else
                        <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            <div class="flex justify-between gap-3"><dt class="text-iron-400">Percobaan</dt><dd class="text-iron-200">{{ $delivery->attempts }}×</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-iron-400">Diambil server</dt><dd class="text-iron-200">{{ $delivery->last_sent_at?->diffForHumans() ?? 'Belum' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-iron-400">Butuh pemain online</dt><dd class="text-iron-200">{{ $delivery->requires_online ? 'Ya' : 'Tidak' }}</dd></div>
                            @if ($delivery->delivered_at)
                                <div class="flex justify-between gap-3"><dt class="text-iron-400">Berhasil</dt><dd class="text-iron-200">{{ $delivery->delivered_at->format('d M Y, H:i') }}</dd></div>
                            @endif
                        </dl>
                        @if ($delivery->output)
                            <p @class([
                                'mt-3 rounded-lg px-3 py-2 font-mono text-xs',
                                'bg-red-500/10 text-red-300' => $delivery->status === DeliveryStatus::Failed,
                                'bg-white/5 text-iron-300' => $delivery->status !== DeliveryStatus::Failed,
                            ])>{{ $delivery->output }}</p>
                        @endif
                    @endif

                    <pre class="mt-4 overflow-x-auto rounded-lg bg-ink-950 p-4 font-mono text-sm text-emerald-300">{{ implode("\n", $deliveryCommands) }}</pre>

                    @if ($delivery?->status === DeliveryStatus::Failed && $order->isPending())
                        <form method="POST" action="{{ route('admin.orders.resend-delivery', $order) }}" class="mt-4"
                            data-confirm-label="Kirim ulang" data-confirm-tone="primary"
                            data-confirm="Masukkan pesanan {{ $order->code }} ke antrean lagi? Pastikan penyebab gagalnya sudah diperbaiki.">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10">
                                <x-icon name="arrow-right" /> Kirim ulang
                            </button>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            @if ($order->isPending())
                <form method="POST" action="{{ route('admin.orders.complete', $order) }}" class="card p-5"
                    data-confirm-label="Tandai selesai" data-confirm-tone="success"
                    data-confirm="Tandai pesanan {{ $order->code }} selesai? Kode akan dianggap terpakai.">
                    @csrf
                    <h2 class="font-display text-lg text-white">Sudah diproses?</h2>
                    <p class="mt-1 text-sm text-iron-400">
                        Tandai selesai setelah item dikirim ke pemain. Kode {{ $order->code }} jadi terpakai.
                        @if ($hasOpenDelivery)
                            Pengiriman otomatis ikut dibatalkan, jadi pastikan command sudah dijalankan manual.
                        @endif
                    </p>
                    <button type="submit" class="btn-block mt-4 w-full bg-emerald-500 text-sm text-ink-950">
                        <x-icon name="check" /> Tandai selesai
                    </button>
                </form>

                <form method="POST" action="{{ route('admin.orders.reject', $order) }}" class="card p-5"
                    data-confirm-label="Tolak pesanan" data-confirm-tone="danger"
                    data-confirm="Tolak pesanan {{ $order->code }}? {{ $order->price_coins }} Coin akan dikembalikan ke {{ $order->player->name }}.">
                    @csrf
                    <h2 class="font-display text-lg text-white">Tolak pesanan</h2>
                    <p class="mt-1 text-sm text-iron-400">{{ $order->price_coins }} Coin dikembalikan otomatis ke {{ $order->player->name }}.</p>
                    <label for="reason" class="admin-label mt-4">Alasan (dilihat pemain)</label>
                    <textarea id="reason" name="reason" rows="3" maxlength="500" class="admin-input" placeholder="mis. Nama tag mengandung kata yang tidak diperbolehkan."
                        @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                    @error('reason') <p class="admin-error">{{ $message }}</p> @enderror
                    <button type="submit" class="btn-block mt-4 w-full bg-red-500/15 text-sm text-red-300 hover:bg-red-500/25">
                        <x-icon name="x" /> Tolak & kembalikan Coin
                    </button>
                </form>
            @else
                <div class="card p-5 text-sm text-iron-300">
                    Pesanan ini sudah diproses{{ $order->processed_at ? ' pada '.$order->processed_at->format('d M Y, H:i') : '' }} dan tidak bisa diubah lagi.
                </div>
            @endif
        </aside>
    </div>
</x-layouts.admin>
