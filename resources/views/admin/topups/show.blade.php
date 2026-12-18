{{--
    Detail top up + tombol cek ulang status ke penyedia pembayaran (Midtrans / Tripay).
    @var \App\Models\CoinTopUp $topUp
--}}
<x-layouts.admin :title="'Top Up '.$topUp->code" active="topups" :description="$topUp->package_name.' · '.$topUp->player->name">
    <x-slot:actions>
        <a href="{{ route('admin.topups.index', ['status' => $topUp->status->value]) }}" class="inline-flex items-center gap-2 rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">
            Kembali ke daftar
        </a>
    </x-slot:actions>

    <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-6">
            <section class="card p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-iron-400">Kode / {{ $topUp->gateway === \App\PaymentGateway::Tripay ? 'merchant_ref' : 'order_id' }} {{ $topUp->gateway->label() }}</p>
                        <p class="font-mono text-2xl font-bold text-gold-300 sm:text-3xl">{{ $topUp->code }}</p>
                    </div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold {{ $topUp->status->badgeClasses() }}">{{ $topUp->status->label() }}</span>
                </div>

                <dl class="mt-6 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Pemain</dt>
                        <dd class="mt-1 flex items-center gap-2 text-white">
                            <img src="https://mc-heads.net/avatar/{{ $topUp->player->name }}/32" alt="" class="size-6 rounded [image-rendering:pixelated]">
                            <span class="font-semibold">{{ $topUp->player->name }}</span>
                            <span class="text-iron-400">· saldo {{ number_format($topUp->player->coin_balance, 0, ',', '.') }} Coin</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Paket</dt>
                        <dd class="mt-1 flex flex-wrap items-center gap-2 text-white">{{ $topUp->package_name }} · <x-coin-price :amount="$topUp->coin_amount" size="sm" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Harga</dt>
                        <dd class="mt-1 font-semibold text-white">{{ $topUp->formattedPrice() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Dibuat</dt>
                        <dd class="mt-1 text-white">{{ $topUp->created_at->format('d M Y, H:i') }} <span class="text-iron-400">· batas bayar {{ $topUp->expires_at->format('H:i') }}</span></dd>
                    </div>
                    @if ($topUp->paid_at)
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Dibayar</dt>
                            <dd class="mt-1 text-white">{{ $topUp->paid_at->format('d M Y, H:i') }}</dd>
                        </div>
                    @endif
                    @if ($topUp->reversed_at)
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-wider text-iron-500">Dibatalkan</dt>
                            <dd class="mt-1 text-white">{{ $topUp->reversed_at->format('d M Y, H:i') }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($topUp->note)
                    <p class="mt-5 rounded-lg bg-red-500/10 px-4 py-3 text-sm text-red-200"><span class="font-semibold text-red-300">Catatan:</span> {{ $topUp->note }}</p>
                @endif
            </section>

            <section class="card p-5 sm:p-6">
                <h2 class="font-display text-xl text-white">Mutasi Coin dari top up ini</h2>
                @if ($topUp->coinTransactions->isEmpty())
                    <p class="mt-2 text-sm text-iron-400">Belum ada Coin yang masuk.</p>
                @else
                    <ul class="mt-3 divide-y divide-white/5 text-sm">
                        @foreach ($topUp->coinTransactions as $transaction)
                            <li class="flex items-center justify-between gap-4 py-2.5">
                                <span class="text-iron-200">{{ $transaction->description }} <span class="text-xs text-iron-500">· {{ $transaction->created_at->format('d M Y, H:i') }}</span></span>
                                <span @class(['shrink-0 font-bold', 'text-emerald-400' => $transaction->amount > 0, 'text-red-300' => $transaction->amount < 0])>
                                    {{ $transaction->amount > 0 ? '+' : '−' }}{{ number_format(abs($transaction->amount), 0, ',', '.') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            <section class="card p-5">
                <h2 class="font-display text-lg text-white">{{ $topUp->gateway->label() }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-iron-400">Mode</dt><dd class="text-white">{{ $topUp->gateway_mode === 'production' ? 'Production' : ($topUp->gateway_mode === 'sandbox' ? 'Sandbox' : '—') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-iron-400">Status</dt><dd class="font-mono text-white">{{ $topUp->gateway_status ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-iron-400">Metode</dt><dd class="font-mono text-white">{{ $topUp->payment_type ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="shrink-0 text-iron-400">{{ $topUp->gateway === \App\PaymentGateway::Tripay ? 'Reference' : 'Transaction ID' }}</dt><dd class="truncate font-mono text-xs text-white" title="{{ $topUp->gateway_transaction_id }}">{{ $topUp->gateway_transaction_id ?? '—' }}</dd></div>
                </dl>
                <form method="POST" action="{{ route('admin.topups.sync', $topUp) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="btn-block w-full bg-white/10 text-sm text-white hover:bg-white/15">
                        <x-icon name="clock" /> Cek ulang status ke {{ $topUp->gateway->label() }}
                    </button>
                </form>
                <p class="mt-2 text-xs text-iron-500">Pakai ini kalau pemain sudah bayar tapi Coin belum masuk. Coin tidak akan masuk dua kali.</p>
            </section>
        </aside>
    </div>
</x-layouts.admin>
