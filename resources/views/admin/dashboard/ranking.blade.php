{{--
    Daftar peringkat di dashboard (produk, kategori, pembeli) dengan batang omzet relatif terhadap peringkat pertama.
    @var list<array<string, mixed>> $rows setiap baris punya 'gross' dan kunci $nameKey & $countKey
    @var string $nameKey
    @var \Closure(array): string $detail teks kecil di bawah nama
    @var string $countLabel
    @var string $countKey
    @var bool $withAvatar
--}}
@php
    $withAvatar ??= false;
    $topGross = max(1, $rows[0]['gross'] ?? 0);
@endphp

@if ($rows === [])
    <p class="px-5 py-6 text-sm text-iron-400">Belum ada penjualan di periode ini.</p>
@else
    <ol class="mt-2 divide-y divide-white/5 pb-2">
        @foreach ($rows as $row)
            @php $detailText = $detail($row); @endphp
            <li class="flex items-center gap-3 px-5 py-2.5">
                <span class="w-5 shrink-0 text-right text-xs font-bold text-iron-500 tabular-nums">{{ $loop->iteration }}</span>
                @if ($withAvatar)
                    <img src="https://mc-heads.net/avatar/{{ rawurlencode($row[$nameKey]) }}/32" alt="" width="24" height="24"
                        class="size-6 shrink-0 rounded [image-rendering:pixelated]" loading="lazy">
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="truncate font-semibold text-white">{{ $row[$nameKey] }}</p>
                        <p class="shrink-0 text-sm font-semibold text-white tabular-nums">{{ \App\Rupiah::format($row['gross']) }}</p>
                    </div>
                    <div class="mt-0.5 flex items-baseline justify-between gap-3 text-xs text-iron-500">
                        <p class="truncate">{{ $detailText }}</p>
                        <p class="shrink-0 tabular-nums">{{ number_format($row[$countKey], 0, ',', '.') }} {{ $countLabel }}</p>
                    </div>
                    <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-white/5" aria-hidden="true">
                        <div class="h-full rounded-full bg-gold-400/70" style="width: {{ $row['gross'] / $topGross * 100 }}%"></div>
                    </div>
                </div>
            </li>
        @endforeach
    </ol>
@endif
