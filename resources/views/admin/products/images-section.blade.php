{{--
    Gambar produk: upload beberapa sekaligus, urutkan (seret atau tombol panah), hapus. Gambar pertama = gambar utama di list store.
    Urutan dikirim di image_order[]: path gambar lama, atau "new:N" = file ke-N di gallery_images[]. Perilakunya di app.js ([data-product-images]).
    @var \App\Models\Product $product
--}}
@php
    use App\Http\Requests\Admin\ProductRequest;

    $savedImages = $product->images ?? [];
    $submittedOrder = array_values(array_filter((array) old('image_order', []), is_string(...)));
    /** Setelah validasi gagal: pertahankan urutan & penghapusan tadi. File baru harus dipilih ulang (batasan browser). */
    $currentImages = old('image_order') === null ? $savedImages : array_values(array_intersect($submittedOrder, $savedImages));
    $mustReselectFiles = collect($submittedOrder)->contains(fn (string $token): bool => str_starts_with($token, 'new:'));
@endphp

<section class="card space-y-4 p-5 sm:p-6" data-product-images data-max-images="{{ ProductRequest::MAX_IMAGES }}">
    <div>
        <h2 class="font-display text-xl text-white">Gambar produk</h2>
        <p class="mt-1 text-sm text-iron-400">Opsional. Gambar pertama tampil di list store, semuanya tampil di halaman detail. Khusus rank, list tetap memakai ikon rank.</p>
    </div>

    {{-- Penanda urutan ikut dikirim, supaya menghapus semua gambar tetap terbaca. --}}
    <input type="hidden" name="image_order[]" value="">

    <ul class="grid grid-cols-2 gap-3 empty:hidden sm:grid-cols-3 lg:grid-cols-4" data-images-list>@foreach ($currentImages as $path)@include('admin.products.image-item', ['path' => $path])@endforeach</ul>

    <template data-image-template>@include('admin.products.image-item', ['path' => null])</template>

    <label class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-white/15 bg-ink-950/60 px-4 py-6 text-center transition hover:border-gold-400/60 has-focus-visible:ring-2 has-focus-visible:ring-gold-300 has-aria-invalid:border-red-500/70">
        <x-icon name="image" class="size-7 text-iron-400" />
        <span class="text-sm font-semibold text-iron-100">Tambah gambar (bisa beberapa sekaligus)</span>
        <span class="text-xs text-iron-400">PNG, JPG, WebP, atau GIF · maks 2 MB per gambar · maks {{ ProductRequest::MAX_IMAGES }} gambar</span>
        <input type="file" name="gallery_images[]" multiple accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only" data-images-input
            @if ($errors->has('gallery_images') || $errors->has('gallery_images.*')) aria-invalid="true" @endif>
    </label>

    <p class="admin-error" data-images-message aria-live="polite" hidden></p>
    @error('gallery_images') <p class="admin-error">{{ $message }}</p> @enderror
    @foreach ($errors->get('gallery_images.*') as $messages)
        <p class="admin-error">{{ $messages[0] }}</p>
    @endforeach
    @if ($mustReselectFiles)
        <p class="admin-error">Gambar baru tadi belum tersimpan. Pilih lagi filenya.</p>
    @endif
    <p class="admin-hint">Seret gambar atau pakai tombol panah untuk mengatur urutannya, lalu simpan produk.</p>
</section>
