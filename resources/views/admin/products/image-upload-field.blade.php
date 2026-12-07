{{--
    Upload gambar produk (disimpan di type_attributes[$key]). Kosongkan untuk tetap memakai gambar lama.
    @var \App\Models\Product $product
    @var string $key  key di type_attributes, mis. image_path
    @var string $label
    @var string $hint
    @var string|null $fieldId  id input bila key yang sama dipakai di dua fieldset
--}}
@php
    $id = $fieldId ?? "image_{$key}";
    $currentUrl = $product->typeImageUrl($key);
@endphp

<div data-image-upload>
    <span class="admin-label">{{ $label }} <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></span>
    <div class="mt-2 flex items-center gap-3">
        <span class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-lg border border-white/10 bg-ink-950 bg-[repeating-conic-gradient(rgb(255_255_255/0.04)_0_25%,transparent_0_50%)] bg-size-[16px_16px] text-iron-500">
            <img src="{{ $currentUrl }}" alt="" data-image-preview @class(['max-h-16 max-w-16 object-contain [image-rendering:pixelated]', 'hidden' => ! $currentUrl])>
            <x-icon name="image" data-image-placeholder @class(['size-6', 'hidden' => $currentUrl]) />
        </span>

        <div class="min-w-0 flex-1 space-y-2">
            <label for="{{ $id }}" class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                <x-icon name="image" /> {{ $currentUrl ? 'Ganti gambar' : 'Pilih gambar' }}
                <input id="{{ $id }}" name="images[{{ $key }}]" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only"
                    data-image-input @error("images.{$key}") aria-invalid="true" @enderror>
            </label>
            <p class="truncate text-xs text-iron-400" data-image-filename>{{ $hint }}</p>
            @if ($currentUrl)
                <label class="flex cursor-pointer items-center gap-2 text-xs text-red-300">
                    <input type="checkbox" name="remove_images[{{ $key }}]" value="1" class="size-4 rounded border-white/20 bg-ink-950 accent-red-500" data-image-remove>
                    Hapus gambar ini
                </label>
            @endif
        </div>
    </div>
    @error("images.{$key}") <p class="admin-error">{{ $message }}</p> @enderror
</div>
