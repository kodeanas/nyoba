@props(['product', 'detailUrl' => null])

{{--
    Kartu rank: ikon + prefix (type_attributes rank), harga dalam Coin. Warna rank lewat CSS var --rank.
    Tidak ada keranjang: "Beli" langsung (konfirmasi potong saldo Coin), benefit lengkap ada di halaman detail.
    @var \App\Models\Product $product
--}}
@php
    $detailUrl ??= $product->storeUrl();
    $rank = $product->type_attributes ?? [];
    $color = $rank['color'] ?? '#f2c14e';
    $iconUrl = $product->typeImageUrl('icon_path');
    $prefixUrl = $product->typeImageUrl('prefix_path');
    $cheapestOption = $product->cheapestOption();
    $optionCount = count($product->purchaseOptions());
    /** Label diskon kartu: diskon terbesar di antara pilihan durasi. */
    $discountedOption = collect($product->purchaseOptions())->filter->hasDiscount()->sortByDesc(fn ($option) => $option->discountPercent())->first();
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

    <x-coin-price :amount="$cheapestOption->finalPriceCoins()" :old="$cheapestOption->hasDiscount() ? $cheapestOption->priceCoins : null" :from="$optionCount > 1" class="relative" />
    @if ($cheapestOption->isDurationOption)
        <p class="relative mt-1 flex items-center gap-1 text-xs text-iron-400"><x-icon name="clock" class="size-3.5" /> {{ $product->purchaseOptionsSummary() }}</p>
    @endif

    <div class="relative mt-auto grid grid-cols-[auto_1fr] gap-2 pt-3">
        <a href="{{ $detailUrl }}" class="flex items-center justify-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 text-sm font-semibold text-iron-100 transition hover:border-(--rank) hover:bg-white/10"
            aria-label="Detail rank {{ $product->name }}">
            <x-icon name="eye" /> Detail
        </a>
        <a href="{{ $detailUrl }}#beli" class="btn-block bg-gold-400 text-ink-950">
            <x-icon name="cart" /> Beli
        </a>
    </div>
</div>
