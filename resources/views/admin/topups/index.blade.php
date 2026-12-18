{{--
    Riwayat top up Coin (semua server), per status, plus penyedia pembayaran yang sedang aktif.
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\CoinTopUp> $topUps
    @var \App\TopUpStatus $selectedStatus
    @var \Illuminate\Support\Collection<string, int> $statusCounts
    @var string $search
    @var int $revenueToday
    @var int $revenueThisMonth
    @var \App\PaymentGateway $activeGateway
--}}
@php
    use App\Models\CoinPackage;
    use App\TopUpStatus;
@endphp

<x-layouts.admin title="Top Up" active="topups" description="Pembelian Coin pakai QRIS dari semua server. Status mengikuti penyedia pembayaran.">
    <div class="mb-6 grid gap-4 lg:grid-cols-[1fr_1fr_1.4fr]">
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">Pemasukan hari ini</p>
            <p class="mt-1 text-2xl font-bold text-white">{{ CoinPackage::formatRupiah($revenueToday) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">Pemasukan bulan ini</p>
            <p class="mt-1 text-2xl font-bold text-white">{{ CoinPackage::formatRupiah($revenueThisMonth) }}</p>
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
        <nav aria-label="Status top up" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
            @foreach (TopUpStatus::cases() as $status)
                @php $isSelected = $status === $selectedStatus; @endphp
                <a href="{{ route('admin.topups.index', array_filter(['status' => $status->value, 'cari' => $search])) }}"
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

        <form method="GET" action="{{ route('admin.topups.index') }}" role="search" class="lg:w-80">
            <input type="hidden" name="status" value="{{ $selectedStatus->value }}">
            <label for="cari" class="sr-only">Cari kode atau nickname</label>
            <input id="cari" name="cari" type="search" value="{{ $search }}" placeholder="Cari kode (TOPUP-…) atau nickname" class="admin-input mt-0 font-mono">
        </form>
    </div>

    @if ($topUps->isEmpty())
        <div class="card grid place-items-center px-6 py-14 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="coins" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">
                {{ $search !== '' ? "Tidak ada top up \"{$search}\"" : 'Belum ada top up '.strtolower($selectedStatus->shortLabel()) }}
            </h2>
        </div>
    @else
        <div class="card overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="hidden border-b border-white/8 text-xs font-bold uppercase tracking-wider text-iron-500 md:table-header-group">
                    <tr>
                        <th scope="col" class="px-5 py-3">Kode</th>
                        <th scope="col" class="px-5 py-3">Pemain</th>
                        <th scope="col" class="px-5 py-3">Coin</th>
                        <th scope="col" class="px-5 py-3">Harga</th>
                        <th scope="col" class="hidden px-5 py-3 xl:table-cell">Waktu</th>
                        <th scope="col" class="px-5 py-3 text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @foreach ($topUps as $topUp)
                        <tr class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 px-4 py-4 transition hover:bg-white/3 md:table-row md:p-0">
                            <td class="md:px-5 md:py-4">
                                <p class="font-mono font-bold text-gold-300">{{ $topUp->code }}</p>
                                <p class="text-xs text-iron-500">{{ $topUp->package_name }} · {{ $topUp->gateway->label() }}</p>
                            </td>
                            <td class="row-start-2 md:px-5 md:py-4">
                                <div class="flex items-center gap-2">
                                    <img src="https://mc-heads.net/avatar/{{ $topUp->player->name }}/32" alt="" width="24" height="24"
                                        class="size-6 rounded [image-rendering:pixelated]" loading="lazy">
                                    <span class="truncate font-semibold text-white">{{ $topUp->player->name }}</span>
                                </div>
                            </td>
                            <td class="row-start-2 md:px-5 md:py-4">
                                <x-coin-price :amount="$topUp->coin_amount" size="sm" />
                            </td>
                            <td class="hidden px-5 py-4 font-semibold text-white md:table-cell">{{ $topUp->formattedPrice() }}</td>
                            <td class="hidden px-5 py-4 text-iron-400 xl:table-cell">
                                @php $time = $topUp->paid_at ?? $topUp->created_at; @endphp
                                <time datetime="{{ $time->toIso8601String() }}" title="{{ $time->format('d M Y H:i') }}">{{ $time->diffForHumans() }}</time>
                            </td>
                            <td class="row-start-1 col-start-2 md:px-5 md:py-4 md:text-right">
                                <a href="{{ route('admin.topups.show', $topUp) }}"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                                    Detail <x-icon name="arrow-right" />
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($topUps->hasPages())
            <div class="mt-4">{{ $topUps->links() }}</div>
        @endif
    @endif
</x-layouts.admin>
