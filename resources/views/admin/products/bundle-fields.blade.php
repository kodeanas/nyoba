{{--
    Isi paket: daftar produk otomatis + total harga satuannya, gambar paket, dan saklar rank yang sudah dimiliki.
    @var \App\Models\Product $product
    @var list<array{value: string, label: string, group: string, price: int, is_rank: bool, is_hidden: bool}> $bundleItemChoices
    @var \Closure(string, mixed=): mixed $attribute
--}}
@php
    use App\Http\Requests\Admin\ProductRequest;

    $selectedItems = array_pad(array_values(array_map(
        fn (mixed $row): string => is_array($row) ? ($row['product_id'] ?? '').':'.($row['option'] ?? '') : (string) $row,
        (array) $attribute('items', []),
    )), 2, '');
    $choicesByValue = collect($bundleItemChoices)->keyBy('value');
    $choicesByGroup = collect($bundleItemChoices)->groupBy('group');
    $hiddenItemLabels = collect($selectedItems)->map(fn (string $value): ?array => $choicesByValue->get($value))->filter(fn (?array $choice): bool => (bool) ($choice['is_hidden'] ?? false))->pluck('label');
    $unavailableItemCount = collect($selectedItems)->filter(fn (string $value): bool => $value !== '' && ! $choicesByValue->has($value))->count();
    $totalValue = collect($selectedItems)->sum(fn (string $value): int => $choicesByValue->get($value)['price'] ?? 0);
@endphp

<div data-bundle-items data-max-items="{{ ProductRequest::MAX_BUNDLE_ITEMS }}">
    <p class="admin-label">Isi paket</p>
    <div class="mt-2 space-y-2" data-bundle-item-list>
        @foreach ($selectedItems as $value)
            @include('admin.products.bundle-item-row', ['value' => $value, 'choicesByGroup' => $choicesByGroup])
        @endforeach
    </div>

    <template data-bundle-item-template>
        @include('admin.products.bundle-item-row', ['value' => '', 'choicesByGroup' => $choicesByGroup])
    </template>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <button type="button" class="inline-flex items-center gap-2 rounded-lg border border-dashed border-white/20 px-3 py-2 text-sm font-semibold text-iron-200 transition hover:border-gold-400 hover:text-gold-200 disabled:cursor-not-allowed disabled:opacity-40"
            data-bundle-item-add @disabled(count($selectedItems) >= ProductRequest::MAX_BUNDLE_ITEMS)>
            <x-icon name="plus" /> Tambah produk
        </button>
        <p class="text-sm text-iron-400">Total harga satuan: <span class="font-mono font-bold text-white">Rp<span data-bundle-total>{{ number_format($totalValue, 0, ',', '.') }}</span></span></p>
    </div>

    @foreach ($errors->get('type_attributes.items*') as $messages)
        @foreach ((array) $messages as $message)
            <p class="admin-error">{{ $message }}</p>
        @endforeach
    @endforeach

    <p class="admin-hint">Hanya produk otomatis. Rank harus pilihan Permanen, maksimal satu rank per paket. Command tiap produk dijalankan berurutan saat paket dibeli.</p>

    @if ($hiddenItemLabels->isNotEmpty())
        <p class="mt-3 flex gap-2 rounded-lg bg-gold-400/10 px-3 py-2.5 text-sm text-gold-200">
            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $hiddenItemLabels->join(', ', ' dan ') }} sedang disembunyikan dari store, tapi tetap ikut terkirim lewat paket ini.</span>
        </p>
    @endif
    @if ($unavailableItemCount > 0)
        <p class="mt-3 flex gap-2 rounded-lg bg-red-500/10 px-3 py-2.5 text-sm text-red-300">
            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $unavailableItemCount }} isi paket sudah tidak bisa dipakai (produknya jadi custom, pilihannya dihapus, atau command-nya kosong). Pilih ulang sebelum menyimpan.</span>
        </p>
    @endif
</div>

<label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
    <span>
        <span class="block text-sm font-semibold text-white">Potong harga bila rank-nya sudah dimiliki</span>
        <span class="block text-xs text-iron-400">Mati: paket ditutup untuk pemain yang sudah punya rank ini atau lebih tinggi. Nyala: tetap bisa dibeli, harga rank-nya dipotong dan rank tidak dikirim ulang. Pemain dengan rank lebih rendah dapat potongan seperti upgrade.</span>
    </span>
    <input type="checkbox" name="type_attributes[credits_owned_rank]" value="1" class="peer sr-only" @checked((bool) $attribute('credits_owned_rank', false))>
    <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
</label>

<div class="sm:max-w-sm">
    @include('admin.products.image-upload-field', ['key' => 'image_path', 'fieldId' => 'image_bundle_path', 'label' => 'Gambar paket', 'hint' => 'PNG/JPG/WEBP/GIF, maks. 2 MB.'])
</div>
