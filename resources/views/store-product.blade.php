{{--
    Detail produk store (StoreController@product): visual sesuai tipe, benefit lengkap, harga, dan tombol beli.
    Tidak ada keranjang — beli langsung dari halaman ini (potong saldo Coin).
    @var \App\Models\Server $server
    @var array{name: string, edition: string} $player
    @var \App\Models\ProductCategory $category
    @var \App\Models\Product $product
    @var int $categoryProductCount
    @var int $coinBalance
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Product> $relatedProducts
    @var \App\RankStanding $standing  rank permanen pemain di kategori ini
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
    $isSuffixTag = ($details['tag_position'] ?? 'prefix') === 'suffix';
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
        ...($quote->option->hasDiscount() ? [
            ['label' => 'Harga normal', 'value' => $formatNumber($quote->option->priceCoins).' Coin', 'style' => 'strike', 'divider' => true],
            ['label' => 'Diskon '.$quote->option->discountLabel(), 'value' => '−'.$formatNumber($quote->option->discountCoins()).' Coin', 'style' => 'positive'],
        ] : [
            ['label' => 'Harga '.$product->name, 'value' => $formatNumber($quote->option->finalPriceCoins()).' Coin', 'divider' => true],
        ]),
        ...($quote->hasCredit() ? [
            ['label' => $quote->creditLabel(), 'value' => '−'.$formatNumber($quote->creditCoins).' Coin', 'style' => 'positive'],
        ] : []),
        ['label' => 'Bayar', 'value' => $formatNumber($quote->priceCoins).' Coin', 'style' => 'strong'],
        ['label' => 'Saldo sekarang', 'value' => $formatNumber($coinBalance).' Coin'],
        ['label' => 'Saldo setelah beli', 'value' => $formatNumber($coinBalance - $quote->priceCoins).' Coin', 'style' => 'strong'],
    ];
    $confirmLabelFor = fn (PurchaseQuote $quote): string => 'Bayar '.$formatNumber($quote->priceCoins).' Coin';
    $purchaseNote = $product->isCustom()
        ? 'Setelah bayar kamu dapat kode pesanan. Kirim kode itu ke WhatsApp admin supaya pesananmu diproses. Pembelian tidak bisa dibatalkan.'
        : 'Item dikirim otomatis ke akunmu, biasanya kurang dari 1 menit. Pastikan nickname di atas benar, karena pembelian tidak bisa dibatalkan.';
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
                {{-- Visual per tipe --}}
                <section class="card relative grid min-h-72 min-w-0 place-items-center overflow-hidden px-6 py-10 lg:col-start-1" aria-label="Tampilan {{ $product->name }}">
                    <div class="pointer-events-none absolute top-1/2 left-1/2 size-80 -translate-1/2 rounded-full bg-(--accent) opacity-20 blur-3xl"></div>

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
                                <p class="mt-2 font-display text-5xl text-gold-300 sm:text-7xl">${{ $formatNumber((int) ($details['amount'] ?? 0)) }}</p>
                            </div>
                            @break

                        @case(ProductDisplayType::Cosmetic)
                            <div class="relative w-full max-w-md text-center font-mono">
                                <p class="text-4xl font-bold sm:text-5xl" style="color: {{ $accent }}">{{ $details['tag_text'] ?? $product->name }}</p>
                                <div class="mt-8 rounded-lg bg-ink-950/80 px-4 py-3 text-left text-sm ring-1 ring-white/10">
                                    <p class="text-iron-500">Preview chat</p>
                                    <p class="mt-1 truncate">@if ($isSuffixTag)<span class="text-white">{{ $player['name'] }}</span> <span style="color: {{ $accent }}">{{ $details['tag_text'] ?? '' }}</span>@else<span style="color: {{ $accent }}">{{ $details['tag_text'] ?? '' }}</span> <span class="text-white">{{ $player['name'] }}</span>@endif<span class="text-iron-400">: halo semua!</span></p>
                                </div>
                            </div>
                            @break

                        @case(ProductDisplayType::Item)
                            <div class="relative flex flex-col items-center gap-5">
                                @if ($imageUrl = $product->typeImageUrl('image_path'))
                                    <img src="{{ $imageUrl }}" alt="{{ $product->name }}" class="size-40 object-contain [image-rendering:pixelated] drop-shadow-[0_12px_24px_rgb(0_0_0/0.6)] sm:size-48">
                                @else
                                    <x-icon :name="$category->icon" class="size-32 text-(--accent)" />
                                @endif
                                @if (! empty($details['rarity']))
                                    <span class="rounded-full border-2 border-(--accent)/50 px-4 py-1 text-sm font-black uppercase tracking-widest text-(--accent)">{{ $details['rarity'] }}</span>
                                @endif
                            </div>
                            @break

                        @case(ProductDisplayType::Bundle)
                            <div class="relative flex flex-col items-center gap-5">
                                @if ($imageUrl = $product->typeImageUrl('image_path'))
                                    <img src="{{ $imageUrl }}" alt="{{ $product->name }}" class="max-h-48 w-auto object-contain [image-rendering:pixelated] drop-shadow-[0_12px_24px_rgb(0_0_0/0.6)]">
                                @else
                                    <x-icon name="package" class="size-32 text-(--accent)" />
                                @endif
                                <span class="rounded-full border-2 border-(--accent)/50 px-4 py-1 text-sm font-black uppercase tracking-widest text-(--accent)">{{ count($bundleItems) }} produk</span>
                            </div>
                            @break

                        @default
                            <x-icon :name="$category->icon" class="relative size-32 text-gold-300" />
                    @endswitch
                </section>

                {{-- Isi paket --}}
                @if ($bundleItems !== [])
                    @php
                        $bundleValue = $product->bundleValueCoins();
                    @endphp
                    <section class="card min-w-0 p-5 sm:p-6 lg:col-start-1" aria-labelledby="bundle-heading">
                        <h2 id="bundle-heading" class="font-display text-2xl text-white">Isi paket</h2>
                        <ul class="mt-4 divide-y divide-white/5">
                            @foreach ($bundleItems as $item)
                                @php
                                    $itemImageUrl = $item->product->typeImageUrl('icon_path') ?? $item->product->typeImageUrl('image_path');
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
                                    <span class="shrink-0 text-sm text-iron-400">{{ $formatNumber($item->valueCoins()) }} Coin</span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3 flex items-center justify-between gap-3 border-t border-white/8 pt-3 text-sm">
                            <span class="text-iron-400">Total kalau dibeli satuan</span>
                            <span class="font-semibold text-iron-200">{{ $formatNumber($bundleValue) }} Coin</span>
                        </div>
                        @if ($bundleValue > $selectedQuote->option->finalPriceCoins())
                            <p class="mt-1 text-right text-xs font-semibold text-emerald-400">Paket ini hemat {{ $formatNumber($bundleValue - $selectedQuote->option->finalPriceCoins()) }} Coin</p>
                        @endif
                    </section>
                @endif

                {{-- ============ KANAN: ringkasan & beli ============ --}}
                <aside class="min-w-0 space-y-4 lg:sticky lg:top-6 lg:col-start-2 lg:row-span-4 lg:row-start-1" id="beli">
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
                            data-confirm="Periksa lagi rincian di bawah. Saldo Coin langsung terpotong setelah kamu bayar."
                            data-confirm-details="{{ json_encode($purchaseDetailsFor($selectedQuote)) }}" data-confirm-fields-after="4"
                            data-confirm-note="{{ $purchaseNote }}"
                            data-confirm-label="{{ $confirmLabelFor($selectedQuote) }}">
                            @csrf
                            <input type="hidden" name="expected_price" value="{{ $selectedQuote->priceCoins }}" data-expected-price>

                            @if ($standing->hasRank())
                                <p class="mt-4 text-sm text-iron-300">Rank permanen kamu: <span class="font-bold text-white">{{ $standing->ownedProduct->name }}</span></p>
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
                                                    data-expected-price="{{ $quote->priceCoins }}"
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
                                                    {{ $quote->isAvailable() ? $formatNumber($quote->priceCoins).' Coin' : 'Sudah dimiliki' }}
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

                            {{-- Harga (satu panel per pilihan, yang tampil mengikuti pilihan durasi) --}}
                            @foreach ($availableQuotes as $quote)
                                @php
                                    $option = $quote->option;
                                @endphp
                                <div class="mt-5 rounded-xl bg-ink-950/60 p-4 ring-1 ring-white/5" data-option-panel="{{ $option->key }}" @if ($option->key !== $selectedQuote->option->key) hidden @endif>
                                    @if ($option->hasDiscount() || $quote->hasCredit())
                                        @if ($option->hasDiscount())
                                            <div class="flex items-center justify-between gap-2 text-sm">
                                                <span class="text-iron-400">Harga normal</span>
                                                <span class="text-red-400 line-through">{{ $formatNumber($option->priceCoins) }} Coin</span>
                                            </div>
                                            <div class="mt-1 flex items-center justify-between gap-2 text-sm">
                                                <span class="text-iron-400">Diskon</span>
                                                <span class="rounded bg-red-600 px-2 py-0.5 text-xs font-bold text-white">{{ $option->discountLabel() }}</span>
                                            </div>
                                        @endif
                                        @if ($quote->hasCredit())
                                            <div @class(['flex items-center justify-between gap-2 text-sm', 'mt-1' => $option->hasDiscount()])>
                                                <span class="text-iron-400">Harga {{ $product->name }}</span>
                                                <span class="text-iron-200">{{ $formatNumber($option->finalPriceCoins()) }} Coin</span>
                                            </div>
                                            <div class="mt-1 flex items-center justify-between gap-2 text-sm">
                                                <span class="text-iron-400">{{ $quote->creditLabel() }}</span>
                                                <span class="font-semibold text-emerald-400">−{{ $formatNumber($quote->creditCoins) }} Coin</span>
                                            </div>
                                        @endif
                                        <div class="my-3 border-t border-white/8"></div>
                                    @endif
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold uppercase tracking-wider text-iron-400">{{ $quote->hasCredit() ? 'Bayar' : 'Harga' }}{{ $hasDurationOptions ? ' · '.$option->label() : '' }}</span>
                                        <x-coin-price :amount="$quote->priceCoins" size="lg" />
                                    </div>
                                    @if ($option->hasDiscount() || $quote->hasCredit())
                                        <p class="mt-2 text-right text-xs font-semibold text-emerald-400">Hemat {{ $formatNumber($option->priceCoins - $quote->priceCoins) }} Coin</p>
                                    @endif
                                </div>
                            @endforeach

                            {{-- Saldo + beli --}}
                            <div class="mt-4 flex items-center justify-between gap-2 text-sm">
                                <span class="text-iron-400">Saldo kamu</span>
                                <x-coin-price :amount="$coinBalance" size="sm" />
                            </div>

                            @foreach (['coins', 'price'] as $errorKey)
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

                                {{-- Tombol beli, atau Top Up kalau saldo kurang untuk pilihan ini --}}
                                @foreach ($availableQuotes as $quote)
                                    @php
                                        $missingCoins = max($quote->priceCoins - $coinBalance, 0);
                                    @endphp
                                    <div data-option-action="{{ $quote->option->key }}" @if ($quote->option->key !== $selectedQuote->option->key) hidden @endif>
                                        @if ($missingCoins > 0)
                                            <p class="flex items-start gap-2 rounded-lg bg-red-500/10 px-3 py-2 text-xs text-red-300">
                                                <x-icon name="alert" class="mt-0.5 shrink-0" />
                                                Saldo kurang {{ $formatNumber($missingCoins) }} Coin. Top up dulu, lalu kembali ke halaman ini.
                                            </p>
                                            <a href="{{ route('evertalemc.topups.index') }}" class="btn-block mt-3 w-full bg-gold-400 py-3 text-ink-950">
                                                <x-icon name="coins" /> Top Up Coin
                                            </a>
                                        @else
                                            <button type="submit" class="btn-block w-full bg-gold-400 py-3 text-ink-950">
                                                <x-icon name="cart" /> Beli sekarang
                                            </button>
                                            @if ($product->isCustom())
                                                <p class="mt-2 text-center text-xs text-iron-400">Setelah bayar kamu dapat kode pesanan untuk dikirim ke WhatsApp admin.</p>
                                            @endif
                                        @endif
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

                {{-- Cara kerja pembelian --}}
                <section class="card min-w-0 p-5 sm:p-6 lg:col-start-1" aria-labelledby="how-heading">
                    <h2 id="how-heading" class="font-display text-2xl text-white">Cara kerjanya</h2>
                    <ol class="mt-4 grid gap-4 sm:grid-cols-3">
                        @php
                            $steps = $product->isCustom()
                                ? [
                                    ['icon' => 'pencil', 'title' => 'Isi & bayar', 'body' => 'Tulis permintaanmu lalu bayar pakai Coin. Harga sama apa pun permintaannya.'],
                                    ['icon' => 'message', 'title' => 'Kirim kode ke admin', 'body' => 'Kamu dapat kode pesanan. Kirim lewat tombol WhatsApp di halaman pesanan.'],
                                    ['icon' => 'gift', 'title' => 'Admin memproses', 'body' => 'Kalau permintaan ditolak, Coin kamu dikembalikan utuh.'],
                                ]
                                : [
                                    ['icon' => 'cart', 'title' => 'Klik Beli', 'body' => 'Konfirmasi pembelian, saldo Coin langsung terpotong.'],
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
