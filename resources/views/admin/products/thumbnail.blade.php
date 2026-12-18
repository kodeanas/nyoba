{{--
    Gambar kecil produk: gambar utama (ikon rank / gambar pertama), warna tag, atau ikon kategori.
    @var \App\Models\Product $product
--}}
@php
    use App\ProductDisplayType;

    $typeAttributes = $product->type_attributes ?? [];
    $imageUrl = $product->coverImageUrl();
    $color = $typeAttributes['color'] ?? null;
@endphp

<span class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-lg bg-ink-950 ring-1 ring-white/10"
    @if ($color) style="box-shadow: inset 0 -3px 0 {{ $color }}" @endif>
    @if ($imageUrl)
        <img src="{{ $imageUrl }}" alt="" class="size-8 object-contain" data-pixel-image loading="lazy">
    @elseif ($product->category->display_type === ProductDisplayType::Cosmetic && $color)
        <x-icon name="tag" class="size-5" style="color: {{ $color }}" />
    @else
        <x-icon :name="$product->category->icon" class="size-5 text-gold-300" />
    @endif
</span>
