@props(['product', 'detailUrl' => null, 'quotes' => null])

{{--
    Kartu paket: gambar paket (opsional), isi paket, harga paket vs total harga satuan, jadwal & batas beli.
    @var \App\Models\Product $product
    @var list<\App\PurchaseQuote>|null $quotes  harga untuk pemain yang sedang masuk store; null = harga biasa
--}}
@php
    use App\PurchaseQuote;

    $detailUrl ??= $product->storeUrl();
    $quote = ($quotes ?? [PurchaseQuote::fullPrice($product->purchaseOptions()[0])])[0];
    $items = $product->bundleItems();
    $bundleValue = $product->bundleValueCoins();
    $imageUrl = $product->typeImageUrl('image_path');
    $shownItems = array_slice($items, 0, 4);
    $hiddenItemCount = count($items) - count($shownItems);
    /** Coret: total harga satuan bila lebih mahal; selain itu harga normal paket bila sedang diskon. */
    $oldPrice = $bundleValue > $quote->priceCoins ? $bundleValue : ($quote->option->hasDiscount() ? $quote->option->priceCoins : null);
    $savingsPercent = $bundleValue > 0 ? (int) floor(($bundleValue - $quote->option->finalPriceCoins()) * 100 / $bundleValue) : 0;
@endphp

<div {{ $attributes->merge(['class' => 'card group relative flex flex-col overflow-hidden p-5 transition hover:-translate-y-1']) }}>
    <div class="pointer-events-none absolute -top-10 left-1/2 size-40 -translate-x-1/2 rounded-full bg-gold-400 opacity-15 blur-3xl transition group-hover:opacity-30"></div>

    <div class="relative flex items-start justify-between gap-2">
        <h3 class="line-clamp-2 min-h-[2lh] min-w-0 font-display text-xl text-white" title="{{ $product->name }}"><a href="{{ $detailUrl }}" class="hover:underline">{{ $product->name }}</a></h3>
        <div class="flex shrink-0 gap-1.5">
            @if ($product->badge)
                <span class="rounded bg-gold-400 px-2 py-0.5 text-xs font-bold text-ink-950">{{ $product->badge }}</span>
            @endif
            @if ($savingsPercent > 0)
                <span class="rounded bg-red-600 px-2 py-0.5 text-xs font-bold text-white">Hemat {{ $savingsPercent }}%</span>
            @endif
        </div>
    </div>

    @if ($imageUrl)
        <a href="{{ $detailUrl }}" class="relative mt-4 grid min-h-28 place-items-center rounded-xl bg-ink-950/60 px-3 py-4 ring-1 ring-white/5" tabindex="-1" aria-hidden="true">
            <img src="{{ $imageUrl }}" alt="" loading="lazy" class="max-h-24 w-auto object-contain [image-rendering:pixelated] transition group-hover:scale-105">
        </a>
    @endif

    <ul class="relative mt-4 space-y-1.5 text-sm" aria-label="Isi {{ $product->name }}">
        @foreach ($shownItems as $item)
            <li class="flex items-center gap-2 text-iron-200">
                <x-icon name="check" class="size-3.5 shrink-0 text-emerald-400" />
                <span class="truncate">{{ $item->label() }}</span>
            </li>
        @endforeach
        @if ($hiddenItemCount > 0)
            <li class="pl-5.5 text-xs text-iron-400">+{{ $hiddenItemCount }} lainnya</li>
        @endif
    </ul>

    <div class="relative mt-auto pt-4">
        @if ($quote->isOwned)
            <p class="flex items-center gap-1.5 text-sm font-bold text-emerald-400"><x-icon name="check" class="size-4" /> Rank-nya sudah dimiliki</p>
        @else
            <x-coin-price :amount="$quote->priceCoins" :old="$oldPrice" />
            @if ($quote->hasCredit())
                <p class="mt-1 text-xs font-semibold text-gold-200">{{ $quote->creditLabel() }} −{{ number_format($quote->creditCoins, 0, ',', '.') }} Coin</p>
            @endif
        @endif
        @if ($product->available_until || $product->purchase_limit)
            <p class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-iron-400">
                @if ($product->available_until)
                    <span class="flex items-center gap-1"><x-icon name="clock" class="size-3.5" /> Sampai {{ $product->available_until->translatedFormat('d M, H:i') }}</span>
                @endif
                @if ($product->purchase_limit)
                    <span>Maks {{ $product->purchase_limit }}× per pemain</span>
                @endif
            </p>
        @endif

        <div class="mt-3 grid grid-cols-[auto_1fr] gap-2">
            <a href="{{ $detailUrl }}" class="flex items-center justify-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 text-sm font-semibold text-iron-100 transition hover:border-gold-400 hover:bg-white/10"
                aria-label="Detail {{ $product->name }}">
                <x-icon name="eye" /> Detail
            </a>
            @if ($quote->isOwned)
                <span class="btn-block cursor-not-allowed bg-white/5 text-iron-400" aria-disabled="true">Tidak tersedia</span>
            @else
                <a href="{{ $detailUrl }}#beli" class="btn-block bg-gold-400 text-ink-950">
                    <x-icon name="cart" /> Beli
                </a>
            @endif
        </div>
    </div>
</div>
