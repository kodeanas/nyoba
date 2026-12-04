@props(['product', 'detailUrl' => null, 'quotes' => null])

{{--
    Kartu rank: ikon + prefix (type_attributes rank), harga dalam Coin. Warna rank lewat CSS var --rank.
    Tidak ada keranjang: "Beli" langsung (konfirmasi potong saldo Coin), benefit lengkap ada di halaman detail.
    @var \App\Models\Product $product
    @var list<\App\PurchaseQuote>|null $quotes  harga untuk pemain yang sedang masuk store (upgrade / sudah dimiliki); null = harga biasa
--}}
@php
    use App\PurchaseQuote;

    $detailUrl ??= $product->storeUrl();
    $rank = $product->type_attributes ?? [];
    $color = $rank['color'] ?? '#f2c14e';
    $iconUrl = $product->typeImageUrl('icon_path');
    $prefixUrl = $product->typeImageUrl('prefix_path');
    $quotes = collect($quotes ?? array_map(PurchaseQuote::fullPrice(...), $product->purchaseOptions()));
    $availableQuotes = $quotes->filter->isAvailable();
    $isOwned = $availableQuotes->isEmpty();
    $cheapestQuote = $availableQuotes->sortBy(fn (PurchaseQuote $quote): int => $quote->priceCoins)->first();
    $upgradeQuote = $availableQuotes->first(fn (PurchaseQuote $quote): bool => $quote->isUpgrade());
    /** Label diskon kartu: diskon terbesar di antara pilihan durasi yang masih bisa dibeli. */
    $discountedOption = $availableQuotes->map(fn (PurchaseQuote $quote) => $quote->option)->filter->hasDiscount()->sortByDesc(fn ($option) => $option->discountPercent())->first();
@endphp

<div {{ $attributes->merge(['class' => 'card group relative flex flex-col overflow-hidden p-5 transition hover:-translate-y-1']) }} style="--rank: {{ $color }}">
    {{-- Glow warna rank --}}
    <div class="pointer-events-none absolute -top-10 left-1/2 size-40 -translate-x-1/2 rounded-full bg-(--rank) opacity-20 blur-3xl transition group-hover:opacity-35"></div>

    <div class="relative flex items-center justify-between gap-2">
        <h3 class="min-w-0 truncate font-display text-xl text-(--rank)"><a href="{{ $detailUrl }}" class="hover:underline">{{ $product->name }}</a></h3>
        <div class="flex shrink-0 gap-1.5">
            @if ($product->isCustom())
                <span class="rounded bg-amethyst-500 px-2 py-0.5 text-xs font-bold text-white">Custom</span>
            @endif
            @if ($product->badge)
                <span class="rounded bg-gold-400 px-2 py-0.5 text-xs font-bold text-ink-950">{{ $product->badge }}</span>
            @endif
            @if ($discountedOption)
                <span class="rounded bg-red-600 px-2 py-0.5 text-xs font-bold text-white">{{ $discountedOption->discountLabel() }}</span>
            @endif
        </div>
    </div>

    <a href="{{ $detailUrl }}" class="relative mx-auto mt-4 grid size-24 place-items-center" tabindex="-1" aria-hidden="true">
        @if ($iconUrl)
            <img src="{{ $iconUrl }}" alt="" loading="lazy" decoding="async"
                class="size-24 [image-rendering:pixelated] drop-shadow-[0_8px_16px_rgb(0_0_0/0.5)] transition group-hover:scale-110">
        @else
            <x-icon name="crown" class="size-16 text-(--rank) transition group-hover:scale-110" />
        @endif
    </a>
    @if ($prefixUrl)
        <img src="{{ $prefixUrl }}" alt="Prefix {{ $product->name }}" loading="lazy" decoding="async"
            class="relative mx-auto mt-3 mb-4 h-9 w-auto [image-rendering:pixelated]">
    @else
        <p class="relative mt-3 mb-4 text-center font-mono text-lg font-bold text-(--rank)">[{{ strtoupper($product->name) }}]</p>
    @endif

    @if ($isOwned)
        <p class="relative flex items-center gap-1.5 text-sm font-bold text-emerald-400"><x-icon name="check" class="size-4" /> Sudah dimiliki</p>
    @else
        <x-coin-price :amount="$cheapestQuote->priceCoins"
            :old="$cheapestQuote->isUpgrade() ? $cheapestQuote->option->finalPriceCoins() : ($cheapestQuote->option->hasDiscount() ? $cheapestQuote->option->priceCoins : null)"
            :from="$availableQuotes->count() > 1" class="relative" />
        @if ($upgradeQuote)
            <p class="relative mt-1 flex items-center gap-1 text-xs font-semibold text-gold-200">
                <x-icon name="arrow-right" class="size-3.5 -rotate-90" /> Upgrade permanen {{ number_format($upgradeQuote->priceCoins, 0, ',', '.') }} Coin
            </p>
        @endif
        @if ($cheapestQuote->option->isDurationOption)
            <p class="relative mt-1 flex items-center gap-1 text-xs text-iron-400"><x-icon name="clock" class="size-3.5" /> {{ $product->purchaseOptionsSummary() }}</p>
        @endif
    @endif

    <div class="relative mt-auto grid grid-cols-[auto_1fr] gap-2 pt-3">
        <a href="{{ $detailUrl }}" class="flex items-center justify-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 text-sm font-semibold text-iron-100 transition hover:border-(--rank) hover:bg-white/10"
            aria-label="Detail rank {{ $product->name }}">
            <x-icon name="eye" /> Detail
        </a>
        @if ($isOwned)
            <span class="btn-block cursor-not-allowed bg-white/5 text-iron-400" aria-disabled="true">Sudah dimiliki</span>
        @else
            <a href="{{ $detailUrl }}#beli" class="btn-block bg-gold-400 text-ink-950">
                <x-icon name="cart" /> Beli
            </a>
        @endif
    </div>
</div>
