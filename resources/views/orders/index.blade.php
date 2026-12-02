{{--
    Pesanan Saya: riwayat pembelian pemain yang sedang masuk store.
    @var \App\Models\Player $player
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\Order> $orders
--}}
<x-layouts.app title="Pesanan Saya — Store EvertaleMC" active="store">
    <div class="mx-auto max-w-3xl px-4 pt-6 pb-16">
        <nav aria-label="Breadcrumb" class="text-sm">
            <ol class="flex flex-wrap items-center gap-1.5 text-iron-400">
                <li><a href="{{ route('evertalemc.store') }}" class="hover:text-white">Store</a></li>
                <li aria-hidden="true">/</li>
                <li class="font-semibold text-white" aria-current="page">Pesanan saya</li>
            </ol>
        </nav>

        <div class="mt-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-3xl text-white sm:text-4xl">Pesanan saya</h1>
                <p class="mt-1 text-sm text-iron-400">Akun <span class="font-semibold text-white">{{ $player->name }}</span> · {{ $player->editionLabel() }}</p>
            </div>
            <div class="rounded-xl border border-gold-500/30 bg-gold-900/40 px-4 py-2 text-right">
                <p class="text-[11px] font-bold uppercase tracking-wider text-iron-400">Saldo kamu</p>
                <x-coin-price :amount="$player->coin_balance" />
            </div>
        </div>

        @if ($orders->isEmpty())
            <div class="card mt-6 grid place-items-center px-6 py-14 text-center">
                <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                    <x-icon name="package" class="size-7" />
                </span>
                <h2 class="mt-4 font-display text-xl text-white">Belum ada pesanan</h2>
                <p class="mt-1 text-sm text-iron-400">Pembelian kamu di store akan muncul di sini.</p>
                <a href="{{ route('evertalemc.store') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                    <x-icon name="basket" /> Ke store
                </a>
            </div>
        @else
            <ul class="mt-6 space-y-3">
                @foreach ($orders as $order)
                    <li>
                        <a href="{{ route('evertalemc.orders.show', $order) }}" class="card flex items-center gap-4 p-4 transition hover:border-white/20">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-sm font-bold text-gold-300">{{ $order->code }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $order->status->badgeClasses() }}">{{ $order->status->shortLabel() }}</span>
                                </div>
                                <p class="mt-1 truncate font-semibold text-white">{{ $order->product_name }} <span class="font-normal text-iron-400">· {{ $order->category_name }}</span></p>
                                <p class="text-xs text-iron-500">{{ $order->created_at->format('d M Y, H:i') }}</p>
                                @if ($order->admin_note && $order->status === \App\OrderStatus::Rejected)
                                    <p class="mt-1 truncate text-xs text-red-300">Ditolak: {{ $order->admin_note }}</p>
                                @endif
                            </div>
                            <div class="flex shrink-0 items-center gap-3">
                                <x-coin-price :amount="$order->price_coins" size="sm" />
                                <x-icon name="arrow-right" class="text-iron-500" />
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>

            @if ($orders->hasPages())
                <div class="mt-4">{{ $orders->links() }}</div>
            @endif
        @endif
    </div>
</x-layouts.app>
