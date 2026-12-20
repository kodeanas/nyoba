@props(['product', 'detailUrl' => null])

{{--
    Kartu produk store untuk tipe Balance (mata uang), Item, dan Kosmetik/Tag. Rank memakai <x-rank-card>.
    Bagian atas kartu berbeda per tipe; harga, deskripsi, dan tombol sama.
    @var \App\Models\Product $product
--}}
@php
    $detailUrl ??= $product->storeUrl();
    use App\ProductDisplayType;

    $type = $product->category->display_type;
    $details = $product->type_attributes ?? [];
    $accent = match ($type) {
        ProductDisplayType::Cosmetic => $details['color'] ?? '#c77be6',
        ProductDisplayType::Item => match ($details['rarity'] ?? null) {
            'Legendary' => '#f2a13a',
            'Epic' => '#9a5cff',
            'Rare' => '#4cbcf5',
            'Uncommon' => '#6fd07a',
            default => '#a8a8b8',
        },
        default => '#f2c14e',
    };
    $coverUrl = $product->coverImageUrl();
    $cheapestOption = $product->cheapestOption();
    $optionCount = count($product->purchaseOptions());
    /** Label diskon kartu: diskon terbesar di antara pilihan durasi. */
    $discountedOption = collect($product->purchaseOptions())->filter->hasDiscount()->sortByDesc(fn ($option) => $option->discountPercent())->first();
@endphp

<div {{ $attributes->merge(['class' => 'card group relative flex flex-col overflow-hidden p-5 transition hover:-translate-y-1']) }} style="--accent: {{ $accent }}">
    <div class="pointer-events-none absolute -top-10 left-1/2 size-40 -translate-x-1/2 rounded-full bg-(--accent) opacity-15 blur-3xl transition group-hover:opacity-30"></div>

    <div class="relative flex items-start justify-between gap-2">
        <h3 class="line-clamp-2 min-h-[2lh] min-w-0 font-display text-xl text-white" title="{{ $product->name }}"><a href="{{ $detailUrl }}" class="hover:underline">{{ $product->name }}</a></h3>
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

    {{-- Bagian visual per tipe --}}
    <a href="{{ $detailUrl }}" class="relative mt-4 grid min-h-28 grid-cols-1 place-items-center rounded-xl bg-ink-950/60 px-3 py-5 ring-1 ring-white/5" tabindex="-1" aria-hidden="true">
        @switch($type)
            @case(ProductDisplayType::Currency)
                <span class="text-center">
                    @if ($coverUrl)
                        <img src="{{ $coverUrl }}" alt="" loading="lazy" data-pixel-image class="mx-auto mb-3 h-20 w-auto max-w-full object-contain transition group-hover:scale-105">
                    @endif
                    <span class="block text-xs font-semibold uppercase tracking-widest text-iron-400">Balance</span>
                    @if ($product->isCustomBalance())
                        <span class="mt-1 block font-display text-3xl text-gold-300 transition group-hover:scale-105">Nominal bebas</span>
                        <span class="mt-1 block text-xs text-iron-300">Rp1.000 = ${{ number_format($product->balancePerThousand(), 0, ',', '.') }}</span>
                    @else
                        <span class="mt-1 block font-display text-3xl text-gold-300 transition group-hover:scale-105">${{ number_format($details['amount'] ?? 0, 0, ',', '.') }}</span>
                    @endif
                </span>
                @break

            @case(ProductDisplayType::Cosmetic)
                <span class="w-full text-center font-mono text-sm">
                    @if ($coverUrl)
                        <img src="{{ $coverUrl }}" alt="" loading="lazy" data-pixel-image class="mx-auto mb-3 h-20 w-auto max-w-full object-contain transition group-hover:scale-105">
                    @endif
                    <span class="block text-lg font-bold transition group-hover:scale-105" style="color: {{ $accent }}">{{ $details['tag_text'] ?? $product->name }}</span>
                    <span class="mt-2 block truncate text-xs text-iron-500"><span class="text-white">Steve</span> <span style="color: {{ $accent }}">{{ $details['tag_text'] ?? '' }}</span>: halo semua!</span>
                </span>
                @break

            @case(ProductDisplayType::Item)
                <span class="flex flex-col items-center gap-3">
                    @if ($coverUrl)
                        <img src="{{ $coverUrl }}" alt="" loading="lazy" data-pixel-image class="h-20 w-auto max-w-full object-contain transition group-hover:scale-110">
                    @else
                        <x-icon :name="$product->category->icon" class="size-12 text-(--accent) transition group-hover:scale-110" />
                    @endif
                    @if (! empty($details['rarity']))
                        <span class="rounded-full border border-(--accent)/40 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-(--accent)">{{ $details['rarity'] }}</span>
                    @endif
                </span>
                @break

            @default
                <x-icon :name="$product->category->icon" class="size-12 text-gold-300" />
        @endswitch
    </a>

    @if ($type === ProductDisplayType::Item && ! empty($details['enchantments']))
        <ul class="relative mt-3 flex flex-wrap gap-1.5" aria-label="Enchant">
            @foreach ($details['enchantments'] as $enchantment)
                <li class="rounded bg-amethyst-500/15 px-2 py-0.5 text-[11px] font-semibold text-amethyst-400">{{ $enchantment }}</li>
            @endforeach
        </ul>
    @endif

    @if ($product->short_description)
        <p class="relative mt-3 text-sm text-iron-400">{{ $product->short_description }}</p>
    @endif

    <div class="relative mt-auto pt-4">
        <x-price :amount="$cheapestOption->finalPrice()" :old="$cheapestOption->hasDiscount() ? $cheapestOption->price : null" :from="$optionCount > 1 || $product->isCustomBalance()" />
        @if ($cheapestOption->isDurationOption)
            <p class="mt-1 flex items-center gap-1 text-xs text-iron-400"><x-icon name="clock" class="size-3.5" /> {{ $product->purchaseOptionsSummary() }}</p>
        @elseif ($product->duration_days)
            <p class="mt-1 flex items-center gap-1 text-xs text-iron-400"><x-icon name="clock" class="size-3.5" /> Berlaku {{ $product->duration_days }} hari</p>
        @endif

        <div class="mt-3 grid grid-cols-[auto_1fr] gap-2">
            <a href="{{ $detailUrl }}" class="flex items-center justify-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 text-sm font-semibold text-iron-100 transition hover:border-(--accent) hover:bg-white/10"
                aria-label="Detail {{ $product->name }}">
                <x-icon name="eye" /> Detail
            </a>
            <a href="{{ $detailUrl }}#beli" class="btn-block bg-gold-400 text-ink-950">
                <x-icon name="cart" /> Beli
            </a>
        </div>
    </div>
</div>
