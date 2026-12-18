{{--
    Satu gambar di bagian "Gambar produk". Yang paling depan mendapat label "Utama" (CSS first).
    @var string|null $path  path gambar tersimpan; null = kerangka gambar baru yang diisi app.js
--}}
@php
    $buttonClass = 'grid size-8 place-items-center rounded-md bg-white/5 transition hover:bg-white/15 hover:text-white disabled:pointer-events-none disabled:opacity-30';
@endphp
<li class="group/image overflow-hidden rounded-lg border border-white/10 bg-ink-950 first:border-gold-400" data-image-item draggable="true">
    <input type="hidden" name="image_order[]" value="{{ $path }}" data-image-token>
    <div class="relative aspect-square cursor-grab active:cursor-grabbing">
        <img @if ($path) src="{{ \App\Models\Product::imagePathUrl($path) }}" @endif alt="Gambar produk" draggable="false" class="absolute inset-0 size-full object-contain p-2">
        <span class="absolute top-1.5 left-1.5 hidden rounded bg-gold-400 px-1.5 py-0.5 text-[11px] font-bold text-ink-950 group-first/image:block">Utama</span>
    </div>
    <div class="flex items-center justify-between gap-1 border-t border-white/8 p-1.5">
        <div class="flex gap-1 text-iron-200">
            <button type="button" data-image-move="-1" aria-label="Geser ke depan" title="Geser ke depan" class="{{ $buttonClass }}"><x-icon name="arrow-right" class="size-4 rotate-180" /></button>
            <button type="button" data-image-move="1" aria-label="Geser ke belakang" title="Geser ke belakang" class="{{ $buttonClass }}"><x-icon name="arrow-right" class="size-4" /></button>
        </div>
        <button type="button" data-image-delete aria-label="Hapus gambar" title="Hapus gambar" class="{{ $buttonClass }} text-red-300"><x-icon name="trash" class="size-4" /></button>
    </div>
</li>
