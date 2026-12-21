{{--
    Dashboard admin: analitik penjualan (App\Services\SalesAnalytics). Filter periode & server lewat query string,
    jadi tampilan bisa dibagikan/di-bookmark. Grafik dibuat dengan elemen HTML biasa, tanpa library chart.
    @var array $report lihat SalesAnalytics::report()
    @var \Carbon\CarbonImmutable $from
    @var \Carbon\CarbonImmutable $to
    @var array<string, string> $periods
    @var string|null $selectedPeriod
    @var \App\Models\Server|null $selectedServer
    @var \Illuminate\Support\Collection<int, \App\Models\Server> $servers
    @var \App\PaymentGateway $activeGateway
--}}
@php
    use App\Rupiah;

    $summary = $report['summary'];
    $previous = $report['previous'];
    $points = $report['series']['points'];
    $maxGross = max(1, ...array_column($points, 'gross'));
    $labelStep = max(1, (int) ceil(count($points) / 8));
    $hasSales = $summary['transactions'] > 0 || $summary['refunded_count'] > 0;
    $serverQuery = $selectedServer ? ['server' => $selectedServer->slug] : [];

    /** Perubahan dibanding periode sebelumnya: [teks, naik?] atau null bila tidak bisa dibandingkan. */
    $change = function (int $current, int $before): ?array {
        if ($before === 0) {
            return null;
        }

        $percent = ($current - $before) / $before * 100;

        return [($percent >= 0 ? '+' : '').number_format($percent, 0, ',', '.').'%', $percent >= 0];
    };

    $cards = [
        ['label' => 'Omzet kotor', 'value' => $summary['gross'], 'previous' => $previous['gross'], 'money' => true],
        ['label' => 'Biaya '.$activeGateway->label(), 'value' => $summary['fees'], 'previous' => null, 'money' => true],
        ['label' => 'Pendapatan bersih', 'value' => $summary['net'], 'previous' => $previous['net'], 'money' => true],
        ['label' => 'Transaksi', 'value' => $summary['transactions'], 'previous' => $previous['transactions'], 'money' => false],
    ];
@endphp

<x-layouts.admin title="Dashboard" active="dashboard"
    description="Analitik penjualan {{ $selectedServer?->name ?? 'seluruh network' }}, {{ $from->translatedFormat('j M Y') }}{{ $from->equalTo($to) ? '' : ' – '.$to->translatedFormat('j M Y') }}.">

    {{-- Filter --}}
    <div class="mb-6 space-y-3">
        <nav aria-label="Periode" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
            @foreach ($periods as $periodKey => $periodLabel)
                @php $isSelected = $periodKey === $selectedPeriod; @endphp
                <a href="{{ route('admin.dashboard', ['periode' => $periodKey, ...$serverQuery]) }}"
                    @if ($isSelected) aria-current="page" @endif
                    @class([
                        'inline-flex shrink-0 items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold transition',
                        'border-gold-400 bg-gold-400/10 text-gold-200' => $isSelected,
                        'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => ! $isSelected,
                    ])>{{ $periodLabel }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.dashboard') }}" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
            @if ($selectedPeriod)
                <input type="hidden" name="periode" value="{{ $selectedPeriod }}">
            @endif
            <div class="sm:w-48">
                <label for="server" class="admin-label">Server</label>
                <select id="server" name="server" class="admin-input">
                    <option value="">Semua server</option>
                    @foreach ($servers as $server)
                        <option value="{{ $server->slug }}" @selected($selectedServer?->is($server))>{{ $server->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:flex">
                <div>
                    <label for="dari" class="admin-label">Dari tanggal</label>
                    <input id="dari" name="dari" type="date" max="{{ today()->format('Y-m-d') }}" class="admin-input"
                        value="{{ $selectedPeriod ? '' : $from->format('Y-m-d') }}" @error('dari') aria-invalid="true" @enderror>
                </div>
                <div>
                    <label for="sampai" class="admin-label">Sampai tanggal</label>
                    <input id="sampai" name="sampai" type="date" max="{{ today()->format('Y-m-d') }}" class="admin-input"
                        value="{{ $selectedPeriod ? '' : $to->format('Y-m-d') }}" @error('sampai') aria-invalid="true" @enderror>
                </div>
            </div>
            <button type="submit" class="btn-block bg-gold-400 text-sm text-ink-950">Terapkan</button>
            <p class="text-xs text-iron-500 sm:ml-auto sm:self-center">
                Data {{ $activeGateway->isProduction() ? 'Production' : 'Sandbox (uji coba)' }} · berdasarkan waktu bayar
            </p>
            @if ($errors->hasAny(['dari', 'sampai', 'server']))
                <p class="admin-error w-full">{{ $errors->first('dari') ?: $errors->first('sampai') ?: $errors->first('server') }}</p>
            @endif
        </form>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
        @foreach ($cards as $card)
            @php $delta = $card['previous'] === null ? null : $change($card['value'], $card['previous']); @endphp
            <div class="card p-4">
                <p class="text-xs font-bold uppercase tracking-wider text-iron-500">{{ $card['label'] }}</p>
                <p class="mt-1 text-xl font-bold text-white tabular-nums sm:text-2xl">
                    {{ $card['money'] ? Rupiah::format($card['value']) : number_format($card['value'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-iron-500">
                    @if ($loop->index === 1)
                        @if ($summary['estimated_fees'] > 0)
                            Termasuk estimasi {{ Rupiah::format($summary['estimated_fees']) }}
                        @else
                            {{ $summary['gross'] > 0 ? number_format($summary['fees'] / $summary['gross'] * 100, 1, ',', '.').'% dari omzet' : 'Dari Tripay' }}
                        @endif
                    @elseif ($loop->last)
                        Rata-rata {{ Rupiah::format($summary['average']) }}
                    @endif
                    @if ($delta)
                        <span @class(['font-semibold', 'text-emerald-400' => $delta[1], 'text-red-300' => ! $delta[1]])>{{ $delta[0] }}</span>
                        <span>vs periode sebelumnya</span>
                    @endif
                </p>
            </div>
        @endforeach
    </div>

    @if ($summary['refunded_count'] > 0)
        <p class="mt-3 text-sm text-iron-400">
            {{ $summary['refunded_count'] }} pesanan ditolak & di-refund ({{ Rupiah::format($summary['refunded_amount']) }}) tidak dihitung di omzet; biaya transaksinya tetap terhitung.
        </p>
    @endif

    {{-- Grafik --}}
    <section class="card mt-4 p-5" aria-labelledby="chart-heading">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="chart-heading" class="font-display text-lg text-white">Omzet {{ $report['series']['granularity'] === 'day' ? 'per hari' : 'per bulan' }}</h2>
            <p class="flex items-center gap-4 text-xs text-iron-400">
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-gold-400"></span> Bersih</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-gold-400/30"></span> Biaya</span>
            </p>
        </div>

        @if ($hasSales)
            <div class="mt-4 flex h-48 items-end gap-px sm:gap-1" role="img" aria-label="Grafik omzet {{ count($points) }} {{ $report['series']['granularity'] === 'day' ? 'hari' : 'bulan' }}">
                @foreach ($points as $point)
                    @php
                        $grossHeight = $point['gross'] / $maxGross * 100;
                        $netShare = $point['gross'] > 0 ? max(0, $point['net']) / $point['gross'] * 100 : 0;
                    @endphp
                    <div class="group relative flex h-full min-w-0 flex-1 flex-col justify-end"
                        title="{{ $point['label'] }}: {{ Rupiah::format($point['gross']) }} kotor · {{ Rupiah::format($point['net']) }} bersih · {{ $point['transactions'] }} transaksi">
                        <div class="flex w-full flex-col justify-end overflow-hidden rounded-t-sm bg-gold-400/30 transition group-hover:bg-gold-300/40"
                            style="height: {{ $point['gross'] > 0 ? max($grossHeight, 1.5) : 0 }}%">
                            <div class="w-full bg-gold-400 transition group-hover:bg-gold-300" style="height: {{ $netShare }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-px text-[11px] text-iron-500 sm:gap-1" aria-hidden="true">
                @foreach ($points as $point)
                    <span class="min-w-0 flex-1 overflow-visible whitespace-nowrap">{{ $loop->index % $labelStep === 0 ? $point['label'] : '' }}</span>
                @endforeach
            </div>
        @else
            <p class="mt-4 grid h-48 place-items-center rounded-lg border border-dashed border-white/10 text-sm text-iron-400">Belum ada penjualan di periode ini.</p>
        @endif
    </section>

    <div class="mt-4 grid gap-4 xl:grid-cols-2">
        {{-- Produk terlaris --}}
        <section class="card overflow-hidden" aria-labelledby="products-heading">
            <h2 id="products-heading" class="px-5 pt-5 font-display text-lg text-white">Produk terlaris</h2>
            @include('admin.dashboard.ranking', [
                'rows' => $report['products'],
                'nameKey' => 'name',
                'detail' => fn (array $row): string => $row['category'].($selectedServer ? '' : ' · '.$row['server']),
                'countLabel' => 'terjual',
                'countKey' => 'quantity',
            ])
        </section>

        {{-- Kategori terlaris --}}
        <section class="card overflow-hidden" aria-labelledby="categories-heading">
            <h2 id="categories-heading" class="px-5 pt-5 font-display text-lg text-white">Kategori terlaris</h2>
            @include('admin.dashboard.ranking', [
                'rows' => $report['categories'],
                'nameKey' => 'name',
                'detail' => fn (array $row): string => $selectedServer ? '' : $row['server'],
                'countLabel' => 'terjual',
                'countKey' => 'quantity',
            ])
        </section>

        {{-- Top pembeli --}}
        <section class="card overflow-hidden" aria-labelledby="buyers-heading">
            <h2 id="buyers-heading" class="px-5 pt-5 font-display text-lg text-white">Top pembeli</h2>
            @include('admin.dashboard.ranking', [
                'rows' => $report['buyers'],
                'nameKey' => 'name',
                'detail' => fn (array $row): string => $row['edition'],
                'countLabel' => 'transaksi',
                'countKey' => 'transactions',
                'withAvatar' => true,
            ])
        </section>

        <div class="space-y-4">
            {{-- Konversi --}}
            @php $conversion = $report['conversion']; @endphp
            <section class="card p-5" aria-labelledby="conversion-heading">
                <h2 id="conversion-heading" class="font-display text-lg text-white">Pesanan dibayar</h2>
                <p class="mt-1 text-sm text-iron-400">Dari pesanan yang dibuat di periode ini.</p>
                <div class="mt-4 flex items-end gap-3">
                    <p class="font-display text-4xl text-white tabular-nums">{{ $conversion['rate'] === null ? '–' : number_format($conversion['rate'], 1, ',', '.').'%' }}</p>
                    <p class="pb-1 text-sm text-iron-400">dibayar</p>
                </div>
                @if ($conversion['created'] > 0)
                    <div class="mt-3 flex h-2 overflow-hidden rounded-full bg-white/5" aria-hidden="true">
                        <div class="bg-emerald-500" style="width: {{ $conversion['paid'] / $conversion['created'] * 100 }}%"></div>
                        <div class="bg-white/20" style="width: {{ $conversion['cancelled'] / $conversion['created'] * 100 }}%"></div>
                    </div>
                @endif
                <dl class="mt-3 grid grid-cols-3 gap-2 text-sm">
                    <div><dt class="text-xs text-iron-500">Dibayar</dt><dd class="font-semibold text-emerald-400 tabular-nums">{{ $conversion['paid'] }}</dd></div>
                    <div><dt class="text-xs text-iron-500">Kedaluwarsa</dt><dd class="font-semibold text-iron-200 tabular-nums">{{ $conversion['cancelled'] }}</dd></div>
                    <div><dt class="text-xs text-iron-500">Menunggu</dt><dd class="font-semibold text-frost-300 tabular-nums">{{ $conversion['awaiting'] }}</dd></div>
                </dl>
            </section>

            {{-- Per server --}}
            @if ($selectedServer === null)
                <section class="card overflow-hidden" aria-labelledby="servers-heading">
                    <h2 id="servers-heading" class="px-5 pt-5 font-display text-lg text-white">Per server</h2>
                    @if ($report['servers'] === [])
                        <p class="px-5 py-6 text-sm text-iron-400">Belum ada penjualan.</p>
                    @else
                        <table class="mt-2 w-full text-left text-sm">
                            <thead class="border-b border-white/8 text-xs font-bold uppercase tracking-wider text-iron-500">
                                <tr>
                                    <th scope="col" class="px-5 py-2">Server</th>
                                    <th scope="col" class="px-3 py-2 text-right">Transaksi</th>
                                    <th scope="col" class="px-3 py-2 text-right">Kotor</th>
                                    <th scope="col" class="px-5 py-2 text-right">Bersih</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5">
                                @foreach ($report['servers'] as $row)
                                    <tr>
                                        <th scope="row" class="px-5 py-2.5 font-semibold text-white">{{ $row['name'] }}</th>
                                        <td class="px-3 py-2.5 text-right text-iron-300 tabular-nums">{{ $row['transactions'] }}</td>
                                        <td class="px-3 py-2.5 text-right text-iron-300 tabular-nums">{{ Rupiah::format($row['gross']) }}</td>
                                        <td class="px-5 py-2.5 text-right font-semibold text-white tabular-nums">{{ Rupiah::format($row['net']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @endif
        </div>
    </div>

    <p class="mt-6 text-xs text-iron-500">
        Biaya memakai angka asli dari Tripay. Pesanan yang biayanya tidak tercatat (pesanan lama / Midtrans) memakai estimasi
        {{ Rupiah::format((int) \App\Models\Setting::get(\App\Models\Setting::PAYMENT_FEE_FLAT)) }} + {{ str_replace('.', ',', (string) \App\Models\Setting::get(\App\Models\Setting::PAYMENT_FEE_PERCENT)) }}%,
        bisa diubah di <a href="{{ route('admin.settings', ['tab' => 'pembayaran']) }}" class="font-semibold text-gold-300 hover:underline">Global Setting → Pembayaran</a>.
    </p>
</x-layouts.admin>
