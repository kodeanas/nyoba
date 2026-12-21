{{--
    Detail produk store (StoreController@product): visual sesuai tipe, benefit lengkap, harga, dan tombol beli.
    Tidak ada keranjang — beli langsung dari halaman ini, lalu bayar QRIS di halaman pesanan.
    @var \App\Models\Server $server
    @var array{name: string, edition: string} $player
    @var \App\Models\ProductCategory $category
    @var \App\Models\Product $product
    @var int $categoryProductCount
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Product> $relatedProducts
    @var \App\RankStanding $standing  rank permanen pemain di kategori ini
    @var \App\PurchaseQuote|null $upgradeExample  contoh hitungan upgrade; null = penjelasan upgrade tidak ditampilkan
    @var non-empty-list<\App\PurchaseQuote> $quotes  harga tiap pilihan beli untuk pemain ini
    @var array<int, list<\App\PurchaseQuote>> $cardQuotes  harga produk lain (kartu di bawah)
    @var int $purchaseCount  pembelian pemain yang dihitung untuk batas beli produk ini
--}}
@php
    use App\CustomFieldType;
    use App\ProductDisplayType;
    use App\PurchaseQuote;

    $type = $category->display_type;
    $details = $product->type_attributes ?? [];
    $accent = match ($type) {
        ProductDisplayType::Rank, ProductDisplayType::Cosmetic => $details['color'] ?? '#f2c14e',
        ProductDisplayType::Item => match ($details['rarity'] ?? null) {
            'Legendary' => '#f2a13a',
            'Epic' => '#9a5cff',
            'Rare' => '#4cbcf5',
            'Uncommon' => '#6fd07a',
            default => '#a8a8b8',
        },
        default => '#f2c14e',
    };
    $editionLabels = ['java' => 'Java Edition', 'bedrock' => 'Bedrock Edition'];
    $customFields = $product->isCustom() ? $product->customFieldDefinitions() : [];
    $formatNumber = fn (int $number): string => number_format($number, 0, ',', '.');
    $formatPrice = fn (int $amount): string => \App\Rupiah::format($amount);

    /**
     * Pilihan beli: satu untuk produk biasa, satu per durasi untuk kategori berpilihan durasi.
     * Harganya sudah memperhitungkan rank milik pemain (upgrade bayar selisih / sudah dimiliki).
     */
    $hasDurationOptions = $quotes[0]->option->isDurationOption;
    $availableQuotes = array_values(array_filter($quotes, fn (PurchaseQuote $quote): bool => $quote->isAvailable()));
    $isFullyOwned = $availableQuotes === [];
    $isLimitReached = $product->purchase_limit !== null && $purchaseCount >= $product->purchase_limit;
    $bundleItems = $product->bundleItems();
    /** Pilihan awal: pilihan terakhir pemain (setelah gagal beli), lalu Permanen bila masih bisa dibeli, lalu pilihan pertama. */
    $selectedQuote = collect($availableQuotes)->first(fn (PurchaseQuote $quote): bool => $quote->option->key === old('option'))
        ?? collect($availableQuotes)->first(fn (PurchaseQuote $quote): bool => $quote->option->isDurationOption && $quote->option->durationDays === null)
        ?? $availableQuotes[0]
        ?? $quotes[0];

    /** Rincian di pop up konfirmasi beli (resources/js/dialog.js). Isian produk custom disisipkan JS setelah baris "Server". */
    $purchaseDetailsFor = fn (PurchaseQuote $quote): array => [
        ['label' => 'Produk', 'value' => $product->name.' ('.$category->name.')', 'style' => 'strong'],
        ['label' => 'Masa berlaku', 'value' => $quote->option->durationDays ? $quote->option->durationDays.' hari' : 'Permanen'],
        ['label' => 'Dikirim ke', 'value' => $player['name'].' · '.($editionLabels[$player['edition']] ?? $player['edition'])],
        ['label' => 'Server', 'value' => $server->name],
        /** Urutan sama dengan rumus: potongan rank lama dulu, baru diskon dari sisanya. */
        $quote->hasDiscount()
            ? ['label' => 'Harga normal', 'value' => $formatPrice($quote->option->price), 'style' => 'strike', 'divider' => true]
            : ['label' => 'Harga '.$product->name, 'value' => $formatPrice($quote->option->price), 'divider' => true],
        ...($quote->hasCredit() ? [
            ['label' => $quote->creditLabel(), 'value' => '−'.$formatPrice($quote->credit), 'style' => 'positive'],
        ] : []),
        ...($quote->hasDiscount() ? [
            ['label' => 'Diskon '.$quote->option->discountLabel().($quote->percentDiscountBase() ? ' dari '.$formatPrice($quote->percentDiscountBase()) : ''), 'value' => '−'.$formatPrice($quote->discountAmount()), 'style' => 'positive'],
        ] : []),
        ['label' => 'Total bayar', 'value' => $formatPrice($quote->price), 'style' => 'strong'],
        ['label' => 'Metode', 'value' => 'QRIS'],
    ];
    $confirmLabelFor = fn (PurchaseQuote $quote): string => 'Lanjut bayar '.$formatPrice($quote->price);

    /** Custom balance: rincian pop up diisi JS sesuai nominal yang diketik (__BALANCE__ / __PRICE__). */
    $isCustomBalance = $product->isCustomBalance();
    $customBalanceDetails = [
        ['label' => 'Produk', 'value' => $product->name.' ('.$category->name.')', 'style' => 'strong'],
        ['label' => 'Balance diterima', 'value' => '__BALANCE__', 'style' => 'strong'],
        ['label' => 'Dikirim ke', 'value' => $player['name'].' · '.($editionLabels[$player['edition']] ?? $player['edition'])],
        ['label' => 'Server', 'value' => $server->name],
        ['label' => 'Total bayar', 'value' => '__PRICE__', 'style' => 'strong', 'divider' => true],
        ['label' => 'Metode', 'value' => 'QRIS'],
    ];
    $customPriceValue = old('custom_price');
    $purchaseNote = $product->isCustom()
        ? 'Setelah lanjut, QR QRIS muncul dan berlaku '.\App\Models\Order::PAYMENT_WINDOW_MINUTES.' menit. Setelah bayar kamu dapat kode pesanan untuk dikirim ke WhatsApp admin.'
        : 'Setelah lanjut, QR QRIS muncul dan berlaku '.\App\Models\Order::PAYMENT_WINDOW_MINUTES.' menit. Item dikirim otomatis setelah pembayaran masuk. Pastikan nickname di atas benar.';
@endphp

<x-layouts.app :title="$product->name.' — Store '.$server->name" active="store">
    <div class="mx-auto max-w-6xl px-4 pt-6 pb-16" style="--accent: {{ $accent }}">
        {{-- Breadcrumb --}}
        <nav aria-label="Breadcrumb" class="text-sm">
            <ol class="flex flex-wrap items-center gap-1.5 text-iron-400">
                <li><a href="{{ route('evertalemc.store') }}" class="hover:text-white">Store</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('evertalemc.store.category', $category->slug) }}" class="hover:text-white">{{ $category->name }}</a></li>
                <li aria-hidden="true">/</li>
                <li class="font-semibold text-white" aria-current="page">{{ $product->name }}</li>
            </ol>
        </nav>

        <div class="mt-5 grid gap-6 lg:grid-cols-[1fr_24rem] lg:items-start">
            {{-- HP: visual → ringkasan & beli → detail. Desktop: detail di kiri, ringkasan menempel di kanan. --}}
                {{--
                    Gambar produk + visual per tipe dalam satu slider (geser, panah, thumbnail; perilakunya di app.js, [data-product-slider]).
                    Rank: ikon & prefix di depan. Balance/tag: gambar dulu, lalu visualnya. Selain itu ikon pengganti hanya bila belum ada gambar.
                --}}
                @php
                    $imageUrls = $product->imageUrls();
                    $hasTypeVisual = $imageUrls === [] || match ($type) {
                        ProductDisplayType::Rank => $product->typeImageUrl('icon_path') !== null || $product->typeImageUrl('prefix_path') !== null,
                        ProductDisplayType::Currency, ProductDisplayType::Cosmetic => true,
                        default => false,
                    };
                    /** null = visual per tipe, selain itu URL gambar. */
                    $slides = match (true) {
                        ! $hasTypeVisual => $imageUrls,
                        $type === ProductDisplayType::Rank => [null, ...$imageUrls],
                        default => [...$imageUrls, null],
                    };
                    $hasSlider = count($slides) > 1;
                    $visualLabel = match ($type) {
                        ProductDisplayType::Item => $details['rarity'] ?? null,
                        ProductDisplayType::Bundle => count($bundleItems).' produk',
                        default => null,
                    };
                    $arrowClass = 'absolute top-1/2 grid size-10 -translate-y-1/2 place-items-center rounded-full bg-ink-950/80 text-white ring-1 ring-white/15 transition hover:text-gold-300 disabled:pointer-events-none disabled:opacity-30';
                @endphp
                <section class="card relative min-w-0 overflow-hidden lg:col-start-1" aria-label="Tampilan {{ $product->name }}" data-product-slider>
                    <div class="pointer-events-none absolute top-1/2 left-1/2 size-80 -translate-1/2 rounded-full bg-(--accent) opacity-20 blur-3xl"></div>

                    <div class="relative">
                        <div class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]" data-slider-track @if ($hasSlider) tabindex="0" role="group" aria-label="Gambar {{ $product->name }}, geser untuk melihat lainnya" @endif>
                            @foreach ($slides as $slideUrl)
                                <div class="grid min-h-72 w-full shrink-0 snap-center grid-cols-1 place-items-center px-6 py-10">
                                    @if ($slideUrl)
                                        <img src="{{ $slideUrl }}" alt="{{ $product->name }}" data-pixel-image @if (! $loop->first) loading="lazy" @endif
                                            class="h-52 w-full object-contain drop-shadow-[0_12px_24px_rgb(0_0_0/0.6)] sm:h-72">
                                    @else
                                        @switch($type)
                                            @case(ProductDisplayType::Rank)
                                                <div class="relative flex flex-col items-center gap-6">
                                                    @if ($iconUrl = $product->typeImageUrl('icon_path'))
                                                        <img src="{{ $iconUrl }}" alt="Ikon {{ $product->name }}" class="size-40 [image-rendering:pixelated] drop-shadow-[0_12px_24px_rgb(0_0_0/0.6)] sm:size-48">
                                                    @else
                                                        <x-icon name="crown" class="size-32 text-(--accent)" />
                                                    @endif
                                                    @if ($prefixUrl = $product->typeImageUrl('prefix_path'))
                                                        <img src="{{ $prefixUrl }}" alt="Prefix {{ $product->name }}" class="h-12 w-auto [image-rendering:pixelated] sm:h-14">
                                                    @endif
                                                </div>
                                                @break

                                            @case(ProductDisplayType::Currency)
                                                <div class="relative text-center">
                                                    <p class="text-sm font-semibold uppercase tracking-[0.3em] text-iron-400">Balance in-game</p>
                                                    @if ($product->isCustomBalance())
                                                        <p class="mt-2 font-display text-4xl text-gold-300 sm:text-6xl">Rp1.000 = ${{ $formatNumber($product->balancePerThousand()) }}</p>
                                                        <p class="mt-2 text-sm text-iron-300">Pilih sendiri nominalnya, {{ $formatPrice($product->customBalanceMinPrice()) }} – {{ $formatPrice($product->customBalanceMaxPrice()) }}</p>
                                                    @else
                                                        <p class="mt-2 font-display text-5xl text-gold-300 sm:text-7xl">${{ $formatNumber((int) ($details['amount'] ?? 0)) }}</p>
                                                    @endif
                                                </div>
                                                @break

                                            @case(ProductDisplayType::Cosmetic)
                                                <div class="relative w-full max-w-md text-center font-mono">
                                                    <p class="text-4xl font-bold sm:text-5xl" style="color: {{ $accent }}">{{ $details['tag_text'] ?? $product->name }}</p>
                                                    <div class="mt-8 rounded-lg bg-ink-950/80 px-4 py-3 text-left text-sm ring-1 ring-white/10">
                                                        <p class="text-iron-500">Preview chat</p>
                                                        <p class="mt-1 truncate"><span class="text-white">{{ $player['name'] }}</span> <span style="color: {{ $accent }}">{{ $details['tag_text'] ?? '' }}</span><span class="text-iron-400">: halo semua!</span></p>
                                                    </div>
                                                </div>
                                                @break

                                            @case(ProductDisplayType::Item)
                                                <div class="relative flex flex-col items-center gap-5">
                                                    <x-icon :name="$category->icon" class="size-32 text-(--accent)" />
                                                </div>
                                                @break

                                            @case(ProductDisplayType::Bundle)
                                                <div class="relative flex flex-col items-center gap-5">
                                                    <x-icon name="package" class="size-32 text-(--accent)" />
                                                </div>
                                                @break

                                            @default
                                                <x-icon :name="$category->icon" class="relative size-32 text-gold-300" />
                                        @endswitch
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        @if ($hasSlider)
                            <button type="button" data-slider-step="-1" aria-label="Gambar sebelumnya" class="{{ $arrowClass }} left-3"><x-icon name="arrow-right" class="size-5 rotate-180" /></button>
                            <button type="button" data-slider-step="1" aria-label="Gambar berikutnya" class="{{ $arrowClass }} right-3"><x-icon name="arrow-right" class="size-5" /></button>
                        @endif
                    </div>

                    @if ($visualLabel)
                        <p class="relative -mt-4 pb-6 text-center"><span class="inline-block rounded-full border-2 border-(--accent)/50 px-4 py-1 text-sm font-black uppercase tracking-widest text-(--accent)">{{ $visualLabel }}</span></p>
                    @endif

                    @if ($hasSlider)
                        <div class="relative flex gap-2 overflow-x-auto border-t border-white/8 bg-ink-950/40 p-3">
                            @foreach ($slides as $slideUrl)
                                @php $thumbnailUrl = $slideUrl ?? $product->typeImageUrl('icon_path'); @endphp
                                <button type="button" data-slider-thumbnail aria-label="Lihat gambar {{ $loop->iteration }}" @if ($loop->first) aria-current="true" @endif
                                    class="grid size-16 shrink-0 place-items-center rounded-lg border-2 border-white/10 bg-ink-950 p-1 transition hover:border-white/30 aria-[current=true]:border-gold-400">
                                    @if ($thumbnailUrl)
                                        <img src="{{ $thumbnailUrl }}" alt="" loading="lazy" data-pixel-image class="size-13 object-contain">
                                    @else
                                        <x-icon :name="$category->icon" class="size-6 text-(--accent)" />
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif
                </section>

                {{-- Isi paket --}}
                @if ($bundleItems !== [])
                    @php
                        $bundleValue = $product->bundleValue();
                    @endphp
                    <section class="card min-w-0 p-5 sm:p-6 lg:col-start-1" aria-labelledby="bundle-heading">
                        <h2 id="bundle-heading" class="font-display text-2xl text-white">Isi paket</h2>
                        <ul class="mt-4 divide-y divide-white/5">
                            @foreach ($bundleItems as $item)
                                @php
                                    $itemImageUrl = $item->product->coverImageUrl();
                                @endphp
                                <li class="flex items-center gap-3 py-2.5">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-white/5">
                                        @if ($itemImageUrl)
                                            <img src="{{ $itemImageUrl }}" alt="" class="size-8 object-contain [image-rendering:pixelated]" loading="lazy">
                                        @else
                                            <x-icon :name="$item->product->category->icon" class="size-5 text-iron-300" />
                                        @endif
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-semibold text-white">{{ $item->label() }}</span>
                                        <span class="block text-xs text-iron-400">{{ $item->product->category->name }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm text-iron-400">{{ $formatPrice($item->value()) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3 flex items-center justify-between gap-3 border-t border-white/8 pt-3 text-sm">
                            <span class="text-iron-400">Total kalau dibeli satuan</span>
                            <span class="font-semibold text-iron-200">{{ $formatPrice($bundleValue) }}</span>
                        </div>
                        @if ($bundleValue > $selectedQuote->option->finalPrice())
                            <p class="mt-1 text-right text-xs font-semibold text-emerald-400">Paket ini hemat {{ $formatPrice($bundleValue - $selectedQuote->option->finalPrice()) }}</p>
                        @endif
                    </section>
                @endif

                {{-- ============ KANAN: ringkasan & beli ============ --}}
                <aside class="min-w-0 space-y-4 lg:sticky lg:top-20 lg:col-start-2 lg:row-span-4 lg:row-start-1" id="beli">
                    <div class="card p-5 sm:p-6">
                        <p class="text-xs font-bold uppercase tracking-[0.25em] text-amethyst-400">{{ $category->name }}</p>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <h1 class="font-display text-3xl text-(--accent) sm:text-4xl">{{ $product->name }}</h1>
                            @if ($product->badge)
                                <span class="rounded bg-gold-400 px-2 py-0.5 text-xs font-bold text-ink-950">{{ $product->badge }}</span>
                            @endif
                        </div>
                        @if ($product->short_description)
                            <p class="mt-2 text-sm text-iron-300">{{ $product->short_description }}</p>
                        @endif

                        <dl class="mt-4 flex flex-wrap gap-2 text-xs">
                            <div class="flex items-center gap-1.5 rounded-full bg-white/5 px-3 py-1 text-iron-200">
                                <x-icon name="clock" class="size-3.5" />
                                <dt class="sr-only">Masa berlaku</dt>
                                <dd>{{ $hasDurationOptions ? $product->purchaseOptionsSummary() : $selectedQuote->option->validityLabel() }}</dd>
                            </div>
                            @if ($product->isCustom())
                                <div class="flex items-center gap-1.5 rounded-full bg-amethyst-500/15 px-3 py-1 font-semibold text-amethyst-400">
                                    <x-icon name="pencil" class="size-3.5" />
                                    <dt class="sr-only">Jenis</dt>
                                    <dd>Custom · diproses admin</dd>
                                </div>
                            @elseif ($type === ProductDisplayType::Rank && isset($details['tier']))
                                <div class="flex items-center gap-1.5 rounded-full bg-white/5 px-3 py-1 text-iron-200">
                                    <x-icon name="crown" class="size-3.5" />
                                    <dt class="sr-only">Tingkat</dt>
                                    <dd>Rank ke-{{ $details['tier'] }} dari {{ $categoryProductCount }}</dd>
                                </div>
                            @endif
                            @if ($product->available_until)
                                <div class="flex items-center gap-1.5 rounded-full bg-red-500/15 px-3 py-1 font-semibold text-red-300" title="{{ $product->available_until->format('d M Y H:i') }}">
                                    <x-icon name="clock" class="size-3.5" />
                                    <dt class="sr-only">Dijual sampai</dt>
                                    <dd>Sampai {{ $product->available_until->translatedFormat('d M, H:i') }}</dd>
                                </div>
                            @endif
                            @if ($product->purchase_limit)
                                <div class="flex items-center gap-1.5 rounded-full bg-white/5 px-3 py-1 text-iron-200">
                                    <x-icon name="package" class="size-3.5" />
                                    <dt class="sr-only">Batas beli</dt>
                                    <dd>Maks {{ $product->purchase_limit }}× per pemain · sisa {{ max($product->purchase_limit - $purchaseCount, 0) }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if ($isLimitReached)
                            <div class="mt-5 flex items-start gap-3 rounded-xl bg-white/5 p-4 text-sm text-iron-200 ring-1 ring-white/10">
                                <x-icon name="alert" class="mt-0.5 size-5 shrink-0 text-iron-400" />
                                <p>Kamu sudah membeli produk ini {{ $purchaseCount }}× — batas pembelian per pemain sudah tercapai.</p>
                            </div>
                        @elseif ($isFullyOwned)
                            <div class="mt-5 flex items-start gap-3 rounded-xl bg-emerald-500/10 p-4 text-sm text-emerald-200 ring-1 ring-emerald-500/20">
                                <x-icon name="check" class="mt-0.5 size-5 shrink-0 text-emerald-400" />
                                <p>
                                    @if ($product->isBundle())
                                        Kamu sudah punya rank {{ $product->bundleRankItem()?->product->name }} atau yang lebih tinggi, jadi paket ini tidak bisa dibeli.
                                    @elseif ($standing->ownedProduct?->is($product))
                                        Kamu sudah punya {{ $product->name }} permanen.
                                    @else
                                        Kamu sudah punya {{ $standing->ownedProduct?->name }} permanen, yang lebih tinggi dari {{ $product->name }}.
                                    @endif
                                </p>
                            </div>
                        @else
                        <form method="POST" action="{{ route('evertalemc.store.purchase', [$category->slug, $product->slug]) }}" novalidate data-purchase-form
                            data-confirm-title="Konfirmasi pembelian"
                            data-confirm="Periksa lagi rincian di bawah sebelum lanjut ke pembayaran."
                            data-confirm-details="{{ json_encode($purchaseDetailsFor($selectedQuote)) }}" data-confirm-fields-after="4"
                            data-confirm-note="{{ $purchaseNote }}"
                            data-confirm-label="{{ $confirmLabelFor($selectedQuote) }}">
                            @csrf
                            @unless ($isCustomBalance)
                                <input type="hidden" name="expected_price" value="{{ $selectedQuote->price }}" data-expected-price>
                            @endunless

                            @if ($standing->hasRank())
                                <p class="mt-4 text-sm text-iron-300">Rank permanen kamu: <span class="font-bold text-white">{{ $standing->ownedProduct->name }}</span>. @if ($upgradeExample)<a href="#cara-upgrade" class="font-semibold text-gold-300 hover:underline">Lihat cara hitungnya</a>@endif</p>
                            @elseif ($upgradeExample)
                                <p class="mt-4 text-sm text-iron-300">Sudah punya rank permanen? Upgrade cukup bayar selisihnya. <a href="#cara-upgrade" class="font-semibold text-gold-300 hover:underline">Lihat cara hitungnya</a></p>
                            @endif

                            {{-- Pilihan durasi --}}
                            @if ($hasDurationOptions)
                                <fieldset class="mt-5">
                                    <legend class="text-xs font-bold uppercase tracking-wider text-iron-400">Pilih durasi</legend>
                                    <div class="mt-2 grid grid-cols-2 gap-2">
                                        @foreach ($quotes as $quote)
                                            <label @class([
                                                'group relative flex flex-col rounded-xl border-2 px-3 py-2.5 transition',
                                                'cursor-pointer border-white/10 bg-ink-950/50 hover:border-white/25 has-checked:border-(--accent) has-checked:bg-white/5 has-focus-visible:ring-2 has-focus-visible:ring-gold-300' => $quote->isAvailable(),
                                                'cursor-not-allowed border-dashed border-white/10 opacity-50' => ! $quote->isAvailable(),
                                            ])>
                                                <input type="radio" name="option" value="{{ $quote->option->key }}" class="sr-only" @checked($quote->option->key === $selectedQuote->option->key)
                                                    @disabled(! $quote->isAvailable())
                                                    data-purchase-option
                                                    data-expected-price="{{ $quote->price }}"
                                                    data-confirm-details="{{ json_encode($purchaseDetailsFor($quote)) }}"
                                                    data-confirm-label="{{ $confirmLabelFor($quote) }}">
                                                <span class="flex items-center justify-between gap-2">
                                                    <span class="text-sm font-bold text-white">{{ $quote->option->label() }}</span>
                                                    @if ($quote->isUpgrade())
                                                        <span class="rounded bg-gold-400 px-1.5 py-0.5 text-[10px] font-bold text-ink-950">Upgrade</span>
                                                    @elseif ($quote->isAvailable() && $quote->option->hasDiscount())
                                                        <span class="rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $quote->option->discountLabel() }}</span>
                                                    @endif
                                                </span>
                                                <span class="mt-0.5 text-xs text-iron-300">
                                                    {{ $quote->isAvailable() ? $formatPrice($quote->price) : 'Sudah dimiliki' }}
                                                </span>
                                                <x-icon name="check" class="absolute -top-2 -right-2 hidden size-5 rounded-full bg-(--accent) p-0.5 text-ink-950 group-has-checked:block" />
                                            </label>
                                        @endforeach
                                    </div>
                                    @error('option')
                                        <p class="admin-error">{{ $message }}</p>
                                    @enderror
                                </fieldset>
                            @else
                                @error('option')
                                    <p class="admin-error">{{ $message }}</p>
                                @enderror
                            @endif

                            {{-- Custom balance: pemain mengetik nominal Rupiah (perilakunya di app.js, [data-custom-balance]) --}}
                            @if ($isCustomBalance)
                                @php
                                    $minPrice = $product->customBalanceMinPrice();
                                    $maxPrice = $product->customBalanceMaxPrice();
                                    $presets = array_values(array_filter([10_000, 25_000, 50_000, 100_000], fn (int $preset): bool => $preset >= $minPrice && $preset <= $maxPrice));
                                @endphp
                                <div class="mt-5 rounded-xl bg-ink-950/60 p-4 ring-1 ring-white/5" data-custom-balance
                                    data-rate="{{ $product->balancePerThousand() }}" data-min="{{ $minPrice }}" data-max="{{ $maxPrice }}"
                                    data-confirm-template="{{ json_encode($customBalanceDetails) }}">
                                    <label for="custom_price" class="text-xs font-bold uppercase tracking-wider text-iron-400">Nominal pembelian</label>
                                    <div class="relative mt-2">
                                        <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center font-bold text-iron-400">Rp</span>
                                        <input id="custom_price" name="custom_price" type="number" inputmode="numeric" min="{{ $minPrice }}" max="{{ $maxPrice }}" step="1"
                                            value="{{ $customPriceValue }}" placeholder="{{ number_format($minPrice, 0, '', '') }}" required
                                            class="admin-input mt-0 pl-10 font-mono text-lg" aria-describedby="custom_price_hint" @error('custom_price') aria-invalid="true" @enderror>
                                    </div>
                                    @if ($presets !== [])
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            @foreach ($presets as $preset)
                                                <button type="button" data-custom-balance-preset="{{ $preset }}" class="rounded-full border border-white/10 px-3 py-1 text-xs font-semibold text-iron-200 transition hover:border-white/30 hover:text-white">{{ $formatPrice($preset) }}</button>
                                            @endforeach
                                        </div>
                                    @endif
                                    @error('custom_price')
                                        <p class="admin-error" id="custom_price_hint">{{ $message }}</p>
                                    @else
                                        <p class="admin-hint" id="custom_price_hint" data-custom-balance-hint>{{ $formatPrice($minPrice) }} – {{ $formatPrice($maxPrice) }}, kurs Rp1.000 = ${{ $formatNumber($product->balancePerThousand()) }}</p>
                                    @enderror
                                    <div class="my-3 border-t border-white/8"></div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold uppercase tracking-wider text-iron-400">Kamu dapat</span>
                                        <span class="font-display text-3xl text-gold-300" data-custom-balance-amount aria-live="polite">$0</span>
                                    </div>
                                </div>
                            @endif

                            {{-- Harga (satu panel per pilihan, yang tampil mengikuti pilihan durasi) --}}
                            @foreach ($isCustomBalance ? [] : $availableQuotes as $quote)
                                @php
                                    $option = $quote->option;
                                @endphp
                                <div class="mt-5 rounded-xl bg-ink-950/60 p-4 ring-1 ring-white/5" data-option-panel="{{ $option->key }}" @if ($option->key !== $selectedQuote->option->key) hidden @endif>
                                    @if ($quote->hasDiscount() || $quote->hasCredit())
                                        {{-- Urutan sama dengan rumus: potongan rank lama dulu, baru diskon dari sisanya. --}}
                                        <div class="flex items-center justify-between gap-2 text-sm">
                                            <span class="text-iron-400">Harga normal</span>
                                            <span @class(['text-red-400 line-through' => $quote->hasDiscount(), 'text-iron-200' => ! $quote->hasDiscount()])>{{ $formatPrice($option->price) }}</span>
                                        </div>
                                        @if ($quote->hasCredit())
                                            <div class="mt-1 flex items-center justify-between gap-2 text-sm">
                                                <span class="text-iron-400">{{ $quote->creditLabel() }}</span>
                                                <span class="font-semibold text-emerald-400">−{{ $formatPrice($quote->credit) }}</span>
                                            </div>
                                        @endif
                                        @if ($quote->hasDiscount())
                                            <div class="mt-1 flex items-center justify-between gap-2 text-sm">
                                                <span class="flex items-center gap-2 text-iron-400">Diskon <span class="rounded bg-red-600 px-2 py-0.5 text-xs font-bold text-white">{{ $option->discountLabel() }}</span></span>
                                                <span class="font-semibold text-emerald-400">−{{ $formatPrice($quote->discountAmount()) }}</span>
                                            </div>
                                            @if ($discountBase = $quote->percentDiscountBase())
                                                <p class="mt-1 text-xs text-iron-400">Diskon dihitung dari {{ $formatPrice($discountBase) }}, sisa setelah potongan rank.</p>
                                            @endif
                                        @endif
                                        <div class="my-3 border-t border-white/8"></div>
                                    @endif
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold uppercase tracking-wider text-iron-400">{{ $quote->hasCredit() ? 'Bayar' : 'Harga' }}{{ $hasDurationOptions ? ' · '.$option->label() : '' }}</span>
                                        <x-price :amount="$quote->price" size="lg" />
                                    </div>
                                    @if ($quote->hasDiscount() || $quote->hasCredit())
                                        <p class="mt-2 text-right text-xs font-semibold text-emerald-400">Hemat {{ $formatPrice($option->price - $quote->price) }}</p>
                                    @endif
                                </div>
                            @endforeach

                            @foreach (['price'] as $errorKey)
                                @error($errorKey)
                                    <p class="mt-3 flex items-start gap-2 rounded-lg bg-red-500/10 px-3 py-2 text-xs text-red-300" role="alert">
                                        <x-icon name="alert" class="mt-0.5 shrink-0" /> {{ $message }}
                                    </p>
                                @enderror
                            @endforeach

                            <div class="mt-4">
                                @if ($product->isCustom())
                                    <div class="mb-4 space-y-4 border-t border-white/8 pt-4">
                                        <p class="text-sm font-bold text-white">Isi permintaanmu</p>
                                        @foreach ($customFields as $field)
                                            @php
                                                $fieldId = 'custom-'.$field['key'];
                                                $errorKey = 'custom.'.$field['key'];
                                                $oldValue = old($errorKey);
                                            @endphp
                                            <div>
                                                <label for="{{ $fieldId }}" class="admin-label">
                                                    {{ $field['label'] }}
                                                    @unless ($field['required']) <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span> @endunless
                                                </label>
                                                @switch($field['type'])
                                                    @case(CustomFieldType::Textarea)
                                                        <textarea id="{{ $fieldId }}" name="custom[{{ $field['key'] }}]" rows="3" maxlength="500" class="admin-input"
                                                            placeholder="{{ $field['placeholder'] }}" @required($field['required']) @error($errorKey) aria-invalid="true" @enderror data-confirm-field="{{ $field['label'] }}">{{ $oldValue }}</textarea>
                                                        @break
                                                    @case(CustomFieldType::Color)
                                                        <div class="mt-2 flex items-center gap-2" data-color-field>
                                                            <input type="color" value="{{ preg_match('/^#[0-9a-fA-F]{6}$/', (string) $oldValue) ? $oldValue : '#f2c14e' }}" aria-label="Pilih {{ $field['label'] }}"
                                                                class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-white/10 bg-ink-950 p-1" data-color-picker>
                                                            <input id="{{ $fieldId }}" name="custom[{{ $field['key'] }}]" type="text" maxlength="7" value="{{ $oldValue ?? '#f2c14e' }}"
                                                                class="admin-input mt-0 font-mono" placeholder="#f2c14e" @required($field['required']) @error($errorKey) aria-invalid="true" @enderror data-color-text data-confirm-field="{{ $field['label'] }}">
                                                        </div>
                                                        @break
                                                    @default
                                                        <input id="{{ $fieldId }}" name="custom[{{ $field['key'] }}]" type="text" maxlength="60" value="{{ $oldValue }}" class="admin-input"
                                                            placeholder="{{ $field['placeholder'] }}" @required($field['required']) @error($errorKey) aria-invalid="true" @enderror data-confirm-field="{{ $field['label'] }}">
                                                @endswitch
                                                @error($errorKey) <p class="admin-error">{{ $message }}</p> @enderror
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- Tombol beli per pilihan: lanjut ke halaman pesanan untuk bayar QRIS --}}
                                @foreach ($availableQuotes as $quote)
                                    <div data-option-action="{{ $quote->option->key }}" @if ($quote->option->key !== $selectedQuote->option->key) hidden @endif>
                                        <button type="submit" class="btn-block w-full bg-gold-400 py-3 text-ink-950">
                                            @if ($isCustomBalance)
                                                <x-icon name="cart" /> <span>Beli<span data-custom-balance-button-price></span></span>
                                            @else
                                                <x-icon name="cart" /> Beli · {{ $formatPrice($quote->price) }}
                                            @endif
                                        </button>
                                        <p class="mt-2 text-center text-xs text-iron-400">
                                            {{ $product->isCustom() ? 'Bayar QRIS, lalu kirim kode pesanan ke WhatsApp admin.' : 'Bayar pakai QRIS (semua m-banking & e-wallet).' }}
                                        </p>
                                    </div>
                                @endforeach
                            </div>
                        </form>
                        @endif
                    </div>

                    {{-- Akun penerima --}}
                    <div class="card flex items-center gap-3 p-3">
                        <img src="https://mc-heads.net/avatar/{{ $player['name'] }}/64" alt="" width="40" height="40"
                            class="size-10 rounded-md bg-ink-700 [image-rendering:pixelated]" loading="lazy">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-iron-400">Dikirim ke</p>
                            <p class="truncate font-semibold text-white">{{ $player['name'] }} <span class="font-normal text-iron-400">· {{ $editionLabels[$player['edition']] ?? $player['edition'] }}</span></p>
                        </div>
                        <a href="{{ route('evertalemc.orders.index') }}" class="flex h-9 items-center gap-1.5 rounded-lg bg-white/5 px-3 text-xs font-semibold text-iron-200 transition hover:bg-white/10 hover:text-white" title="Pesanan saya">
                            <x-icon name="package" /> <span class="max-sm:sr-only">Pesanan</span>
                        </a>
                        <form method="POST" action="{{ route('evertalemc.store.leave') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="grid size-9 place-items-center rounded-lg bg-white/5 text-iron-300 transition hover:bg-white/10 hover:text-white" aria-label="Ganti akun" title="Ganti akun">
                                <x-icon name="logout" />
                            </button>
                        </form>
                    </div>
                </aside>

                {{-- Benefit --}}
                @if (! empty($product->benefits))
                    <section class="card min-w-0 p-5 sm:p-6 lg:col-start-1" aria-labelledby="benefit-heading">
                        <h2 id="benefit-heading" class="font-display text-2xl text-white">Yang kamu dapat</h2>
                        <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                            @foreach ($product->benefits as $benefit)
                                <li class="flex items-start gap-3 rounded-lg bg-white/3 px-3 py-2.5 text-sm text-iron-100">
                                    <span class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-emerald-500/20 text-emerald-400">
                                        <x-icon name="check" class="size-3.5" />
                                    </span>
                                    <span class="min-w-0 [&_strong]:font-bold [&_strong]:text-white [&_em]:italic">{{ \App\Models\Product::renderBenefit($benefit) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                {{-- Info khusus tipe --}}
                @if ($type === ProductDisplayType::Item && ! empty($details['enchantments']))
                    <section class="card min-w-0 p-5 sm:p-6 lg:col-start-1" aria-labelledby="enchant-heading">
                        <h2 id="enchant-heading" class="font-display text-2xl text-white">Enchant</h2>
                        <ul class="mt-4 flex flex-wrap gap-2">
                            @foreach ($details['enchantments'] as $enchantment)
                                <li class="rounded-lg bg-amethyst-500/15 px-3 py-1.5 text-sm font-semibold text-amethyst-400">{{ $enchantment }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($upgradeExample)
                    <x-rank-upgrade-guide :example="$upgradeExample" :standing="$standing" class="min-w-0 lg:col-start-1" />
                @endif

                {{-- Cara kerja pembelian --}}
                <section class="card min-w-0 p-5 sm:p-6 lg:col-start-1" aria-labelledby="how-heading">
                    <h2 id="how-heading" class="font-display text-2xl text-white">Cara kerjanya</h2>
                    <ol class="mt-4 grid gap-4 sm:grid-cols-3">
                        @php
                            $steps = $product->isCustom()
                                ? [
                                    ['icon' => 'pencil', 'title' => 'Isi & bayar', 'body' => 'Tulis permintaanmu lalu bayar pakai QRIS. Harga sama apa pun permintaannya.'],
                                    ['icon' => 'message', 'title' => 'Kirim kode ke admin', 'body' => 'Kamu dapat kode pesanan. Kirim lewat tombol WhatsApp di halaman pesanan.'],
                                    ['icon' => 'gift', 'title' => 'Admin memproses', 'body' => 'Kalau permintaan ditolak, admin mengembalikan uangmu utuh.'],
                                ]
                                : [
                                    ['icon' => 'cart', 'title' => 'Beli & bayar', 'body' => 'Klik Beli, lalu scan QR QRIS pakai m-banking atau e-wallet.'],
                                    ['icon' => 'zap', 'title' => 'Diproses otomatis', 'body' => 'Server menjalankan pengiriman ke akun '.$player['name'].'.'],
                                    ['icon' => 'gift', 'title' => 'Masuk ke akunmu', 'body' => 'Biasanya kurang dari 1 menit. Pastikan kamu sudah pernah join server.'],
                                ];
                        @endphp
                        @foreach ($steps as $step)
                            <li class="flex gap-3">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-gold-400/10 text-gold-300">
                                    <x-icon :name="$step['icon']" class="size-5" />
                                </span>
                                <span>
                                    <span class="block text-sm font-bold text-white">{{ $loop->iteration }}. {{ $step['title'] }}</span>
                                    <span class="block text-sm text-iron-400">{{ $step['body'] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                </section>
        </div>

        {{-- ============ PRODUK LAIN ============ --}}
        @if ($relatedProducts->isNotEmpty())
            <section class="mt-12" aria-labelledby="related-heading">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 id="related-heading" class="font-display text-2xl text-white">{{ $category->name }} lainnya</h2>
                    <a href="{{ route('evertalemc.store.category', $category->slug) }}" class="flex items-center gap-1 text-sm font-semibold text-gold-300 hover:text-gold-200">
                        Lihat semua <x-icon name="arrow-right" />
                    </a>
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($relatedProducts as $relatedProduct)
                        @if ($type === ProductDisplayType::Rank)
                            <x-rank-card :product="$relatedProduct" :quotes="$cardQuotes[$relatedProduct->id] ?? null" />
                        @elseif ($type === ProductDisplayType::Bundle)
                            <x-bundle-card :product="$relatedProduct" :quotes="$cardQuotes[$relatedProduct->id] ?? null" />
                        @else
                            <x-product-card :product="$relatedProduct" />
                        @endif
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
