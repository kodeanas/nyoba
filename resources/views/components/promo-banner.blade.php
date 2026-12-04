@props(['banner', 'slideLabel' => null, 'preview' => false])

{{--
    Satu slide banner promo. Warna diatur lewat [data-tone] (lihat app.css).
    Layout mengikuti lebar banner (container query), jadi preview di admin sama dengan tampilan di beranda:
    di bawah ±670px gambar disembunyikan dan teks memenuhi banner.
    Mode preview merender semua elemen (yang kosong disembunyikan) supaya bisa diisi langsung oleh JS form admin.
    @var \App\Models\PromoBanner $banner
--}}
@php
    use App\Models\PromoBanner;

    $imageUrl = $banner->imageUrl();
    $badgeIcons = $preview ? array_keys(PromoBanner::BADGE_ICONS) : array_filter([$banner->badge_icon]);
    $opensInNewTab = $banner->ctaOpensInNewTab();
@endphp

<article {{ $attributes->class('promo-banner @container relative w-full shrink-0 snap-center overflow-hidden') }}
    data-tone="{{ $banner->tone->value }}" @if ($preview) data-banner-preview @else aria-roledescription="slide" @endif
    @if ($slideLabel) aria-label="{{ $slideLabel }}" @endif>
    <div class="promo-banner-glow pointer-events-none absolute -top-24 right-0 size-96 rounded-full blur-3xl"></div>

    <div class="relative grid items-center gap-6 p-6 @2xl:min-h-80 @2xl:p-10 @2xl:data-[has-image=true]:grid-cols-[1.1fr_1fr]"
        data-has-image="{{ $imageUrl ? 'true' : 'false' }}" data-banner-layout>
        <div class="min-w-0">
            <span data-banner-badge data-tone="{{ $banner->badge_tone->value }}" @class([
                'promo-tone-fill inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-black uppercase tracking-wide',
                'hidden' => blank($banner->badge_text),
            ])>
                @foreach ($badgeIcons as $iconName)
                    <x-icon :name="$iconName" data-banner-badge-icon="{{ $iconName }}" @class(['size-3.5', 'hidden' => $iconName !== $banner->badge_icon]) />
                @endforeach
                <span data-banner-text="badge_text">{{ $banner->badge_text }}</span>
            </span>

            <h3 class="mt-3 font-display text-4xl break-words text-white @lg:text-5xl">
                <span data-banner-text="title">{{ $banner->title }}</span>
                @if ($preview || filled($banner->highlight))
                    <span data-banner-text="highlight" @class(['promo-banner-highlight block', 'hidden' => blank($banner->highlight)])>{{ $banner->highlight }}</span>
                @endif
            </h3>

            @if ($preview || filled($banner->description))
                <p data-banner-text="description" @class(['mt-3 max-w-md text-iron-300', 'hidden' => blank($banner->description)])>{{ $banner->description }}</p>
            @endif

            @if ($preview || $banner->hasCta())
                <a href="{{ $preview ? '#' : $banner->cta_url }}" data-banner-cta
                    @class(['btn-block promo-tone-fill mt-5', 'hidden' => ! $banner->hasCta()])
                    @if ($preview) tabindex="-1" aria-hidden="true" @elseif ($opensInNewTab) target="_blank" rel="noopener" @endif>
                    <span data-banner-text="cta_label">{{ $banner->cta_label }}</span>
                    <x-icon :name="$opensInNewTab ? 'external' : 'arrow-right'" />
                </a>
            @endif
        </div>

        @if ($preview || $imageUrl)
            <div data-banner-image-box @class(['relative hidden aspect-2/1 w-full', '@2xl:block' => $imageUrl])>
                <img src="{{ $imageUrl }}" alt="{{ $banner->title }}" loading="lazy" decoding="async" data-banner-image
                    class="size-full object-contain drop-shadow-[0_20px_40px_rgb(0_0_0/0.6)]">
            </div>
        @endif
    </div>
</article>
