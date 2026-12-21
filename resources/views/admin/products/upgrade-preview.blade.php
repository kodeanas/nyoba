{{--
    Proyeksi harga upgrade untuk isian form produk rank yang belum disimpan (Admin\RankUpgradePreviewController).
    Kosong = kategori ini tidak memakai upgrade, panelnya disembunyikan JS.
    @var \App\Models\ProductCategory $category
    @var \App\Models\Product $draft
    @var array{from: list<array{rank: \App\Models\Product, quote: \App\PurchaseQuote, savedPrice: int|null}>, to: list<array{rank: \App\Models\Product, quote: \App\PurchaseQuote, savedPrice: int|null}>}|null $preview
    @var bool $isUpgradeActive
--}}
@php
    use App\Rupiah;
    use App\Services\RankUpgrade;
@endphp

@if ($category->usesRankUpgrade())
    @if ($preview === null)
        <p class="text-sm text-iron-400">{{ $draft->isCustom() ? 'Produk custom selalu dijual harga penuh, tanpa potongan rank lama.' : 'Isi harga Permanen dulu untuk melihat harga upgrade-nya.' }}</p>
    @else
        @unless ($isUpgradeActive)
            <p class="mb-4 rounded-lg bg-gold-500/10 px-3 py-2 text-sm text-gold-200">Plugin belum pernah mengirim data rank pemain, jadi untuk sekarang semua pemain masih membayar harga penuh.</p>
        @endunless

        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ([
                ['title' => "Naik ke {$draft->name}", 'hint' => 'Dibayar pemain yang sudah punya rank di bawahnya.', 'rows' => $preview['from'], 'empty' => 'Belum ada rank permanen di bawah rank ini.', 'prefix' => 'Dari'],
                ['title' => "Naik dari {$draft->name}", 'hint' => 'Dibayar pemilik rank ini untuk rank di atasnya.', 'rows' => $preview['to'], 'empty' => 'Belum ada rank permanen di atas rank ini.', 'prefix' => 'Ke'],
            ] as $group)
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-white">{{ $group['title'] }}</h3>
                    <p class="text-xs text-iron-400">{{ $group['hint'] }}</p>

                    @if ($group['rows'] === [])
                        <p class="mt-3 text-sm text-iron-400">{{ $group['empty'] }}</p>
                    @else
                        <ul class="mt-3 divide-y divide-white/8 border-y border-white/8">
                            @foreach ($group['rows'] as ['rank' => $rank, 'quote' => $quote, 'savedPrice' => $savedPrice])
                                <li class="py-3">
                                    <div class="flex items-baseline justify-between gap-3">
                                        <p class="min-w-0 truncate text-sm text-iron-200">{{ $group['prefix'] }} <span class="font-semibold text-white">{{ $rank->name }}</span>@unless ($rank->is_active) <span class="text-xs text-iron-400">(disembunyikan)</span>@endunless</p>
                                        <p class="shrink-0 font-mono font-bold text-gold-300">{{ Rupiah::format($quote->price) }}</p>
                                    </div>
                                    <p class="mt-0.5 text-xs text-iron-400">
                                        {{ Rupiah::format($quote->option->price) }} − {{ Rupiah::format($quote->credit) }}@if ($quote->hasDiscount()) − {{ Rupiah::format($quote->discountAmount()) }} (diskon {{ ltrim($quote->option->discountLabel(), '-') }})@endif
                                    </p>
                                    @if ($savedPrice !== null && $savedPrice !== $quote->price)
                                        <p class="mt-0.5 text-xs font-semibold {{ $quote->price > $savedPrice ? 'text-red-300' : 'text-emerald-400' }}">
                                            {{ $quote->price > $savedPrice ? 'Naik' : 'Turun' }} {{ Rupiah::format(abs($quote->price - $savedPrice)) }} dari harga sekarang ({{ Rupiah::format($savedPrice) }})
                                        </p>
                                    @endif
                                    @if ($quote->price <= RankUpgrade::MINIMUM_UPGRADE_PRICE)
                                        <p class="mt-1 text-xs font-semibold text-red-300">Pemain hanya bayar harga minimal. Cek lagi harga atau diskonnya.</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="admin-hint mt-4">Hitungannya: harga normal − nilai rank lama − diskon dari sisanya. Nilai rank lama: {{ mb_strtolower($category->upgrade_owned_price->label()) }}, diatur di kategori {{ $category->name }}.</p>
    @endif
@endif
