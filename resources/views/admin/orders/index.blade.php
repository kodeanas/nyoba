{{--
    Daftar pesanan server aktif, per status. Cari pakai kode dari WhatsApp pemain atau nickname.
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\Order> $orders
    @var \App\OrderStatus $selectedStatus
    @var \Illuminate\Support\Collection<string, int> $statusCounts
    @var string $search
    @var int $revenueToday
    @var int $revenueThisMonth
    @var \App\PaymentGateway $activeGateway
--}}
@php
    use App\OrderStatus;
@endphp

<x-layouts.admin title="Pesanan" active="orders"
    description="Pesanan store {{ $adminServer->name }}, dibayar QRIS. Pesanan custom diproses setelah pemain mengirim kodenya lewat WhatsApp.">

    <div class="mb-6 grid gap-4 lg:grid-cols-[1fr_1fr_1.4fr]">
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">Pemasukan hari ini</p>
            <p class="mt-1 text-2xl font-bold text-white">{{ \App\Rupiah::format($revenueToday) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">Pemasukan bulan ini</p>
            <p class="mt-1 text-2xl font-bold text-white">{{ \App\Rupiah::format($revenueThisMonth) }}</p>
        </div>
        <div class="card p-4">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-bold uppercase tracking-wider text-iron-500">Pembayaran: <span class="text-white">{{ $activeGateway->label() }}</span></p>
                @if ($activeGateway->isConfigured())
                    <span @class(['rounded-full px-2.5 py-0.5 text-xs font-bold', 'bg-emerald-500/15 text-emerald-400' => $activeGateway->isProduction(), 'bg-frost-400/15 text-frost-300' => ! $activeGateway->isProduction()])>
                        {{ $activeGateway->isProduction() ? 'Production' : 'Sandbox (uji coba)' }}
                    </span>
                @else
                    <span class="rounded-full bg-red-500/15 px-2.5 py-0.5 text-xs font-bold text-red-300">Kunci belum diisi</span>
                @endif
            </div>
            <p class="mt-2 text-xs text-iron-400">{{ $activeGateway->callbackSettingHint() }}:</p>
            <div class="mt-1.5 flex items-center gap-2">
                <code class="min-w-0 flex-1 truncate rounded bg-ink-950 px-2 py-1.5 font-mono text-xs text-gold-300">{{ $activeGateway->callbackUrl() }}</code>
                <button type="button" data-copy="{{ $activeGateway->callbackUrl() }}" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-white/5 px-2.5 py-1.5 text-xs font-semibold text-iron-200 hover:bg-white/10">
                    <x-icon name="copy" class="size-3.5" /> <span data-copy-label>Salin</span>
                </button>
            </div>
            <a href="{{ route('admin.settings', ['tab' => 'pembayaran']) }}" class="mt-2 inline-block text-xs font-semibold text-gold-300 hover:underline">Ganti penyedia di Global Setting</a>
        </div>
    </div>

    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav aria-label="Status pesanan" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
            @foreach (OrderStatus::cases() as $status)
                @php $isSelected = $status === $selectedStatus; @endphp
                <a href="{{ route('admin.orders.index', array_filter(['status' => $status->value, 'cari' => $search])) }}"
                    @if ($isSelected) aria-current="page" @endif
                    @class([
                        'inline-flex shrink-0 items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-semibold transition',
                        'border-gold-400 bg-gold-400/10 text-gold-200' => $isSelected,
                        'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => ! $isSelected,
                    ])>
                    {{ $status->shortLabel() }} <span class="text-xs opacity-70">{{ $statusCounts[$status->value] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.orders.index') }}" role="search" class="lg:w-80">
            <input type="hidden" name="status" value="{{ $selectedStatus->value }}">
            <label for="cari" class="sr-only">Cari kode atau nickname</label>
            <input id="cari" name="cari" type="search" value="{{ $search }}" placeholder="Cari kode (EVT-…) atau nickname" class="admin-input mt-0 font-mono">
        </form>
    </div>

    @if ($orders->isEmpty())
        <div class="card grid place-items-center px-6 py-14 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="cart" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">
                {{ $search !== '' ? "Tidak ada pesanan \"{$search}\"" : 'Belum ada pesanan '.strtolower($selectedStatus->shortLabel()) }}
            </h2>
            <p class="mt-1 text-sm text-iron-400">Pesanan baru muncul di tab Menunggu.</p>
        </div>
    @else
        <div class="card overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="hidden border-b border-white/8 text-xs font-bold uppercase tracking-wider text-iron-500 md:table-header-group">
                    <tr>
                        <th scope="col" class="px-5 py-3">Kode</th>
                        <th scope="col" class="px-5 py-3">Pemain</th>
                        <th scope="col" class="px-5 py-3">Produk</th>
                        <th scope="col" class="px-5 py-3">Harga</th>
                        <th scope="col" class="hidden px-5 py-3 xl:table-cell">Waktu</th>
                        <th scope="col" class="px-5 py-3 text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @foreach ($orders as $order)
                        <tr class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 px-4 py-4 transition hover:bg-white/3 md:table-row md:p-0">
                            <td class="md:px-5 md:py-4">
                                <p class="font-mono font-bold text-gold-300">{{ $order->code }}</p>
                                @if ($order->delivery && $order->isPending())
                                    <p class="text-xs font-semibold {{ $order->delivery->status === \App\DeliveryStatus::Failed ? 'text-red-300' : 'text-gold-300' }}">{{ $order->delivery->status->label() }}</p>
                                @else
                                    <p class="text-xs text-iron-500">{{ $order->fulfillment_mode->label() }}</p>
                                @endif
                            </td>
                            <td class="row-start-2 md:px-5 md:py-4">
                                <div class="flex items-center gap-2">
                                    <img src="https://mc-heads.net/avatar/{{ $order->player->name }}/32" alt="" width="24" height="24"
                                        class="size-6 rounded [image-rendering:pixelated]" loading="lazy">
                                    <span class="truncate font-semibold text-white">{{ $order->player->name }}</span>
                                </div>
                            </td>
                            <td class="col-span-2 md:px-5 md:py-4">
                                <p class="truncate text-white">{{ $order->product_name }}</p>
                                <p class="truncate text-xs text-iron-500">{{ $order->category_name }}{{ $order->credit_label ? ' · '.$order->credit_label : '' }}</p>
                            </td>
                            <td class="hidden px-5 py-4 md:table-cell">
                                <x-price :amount="$order->price" size="sm" />
                            </td>
                            <td class="hidden px-5 py-4 text-iron-400 xl:table-cell">
                                <time datetime="{{ $order->created_at->toIso8601String() }}" title="{{ $order->created_at->format('d M Y H:i') }}">{{ $order->created_at->diffForHumans() }}</time>
                            </td>
                            <td class="row-start-1 col-start-2 md:px-5 md:py-4 md:text-right">
                                <a href="{{ route('admin.orders.show', $order) }}"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                                    {{ $order->isPending() ? 'Proses' : 'Detail' }} <x-icon name="arrow-right" />
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($orders->hasPages())
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    @endif
</x-layouts.admin>
