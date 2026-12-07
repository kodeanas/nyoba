{{--
    Satu baris isi paket. Nilai pilihan "id-produk:pilihan".
    @var string $value
    @var \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, array{value: string, label: string, group: string, price: int, is_rank: bool, is_hidden: bool}>> $choicesByGroup
--}}
<div class="flex gap-2" data-bundle-item-row>
    <select name="type_attributes[items][]" class="admin-input mt-0 min-w-0 flex-1" aria-label="Produk di paket" data-bundle-item-select>
        <option value="">Pilih produk…</option>
        @foreach ($choicesByGroup as $group => $choices)
            <optgroup label="{{ $group }}">
                @foreach ($choices as $choice)
                    <option value="{{ $choice['value'] }}" data-price="{{ $choice['price'] }}" data-rank="{{ $choice['is_rank'] ? '1' : '' }}" @selected($value === $choice['value'])>
                        {{ $choice['label'] }} · {{ number_format($choice['price'], 0, ',', '.') }} Coin{{ $choice['is_hidden'] ? ' (disembunyikan)' : '' }}
                    </option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <button type="button" class="grid size-10.5 shrink-0 place-items-center rounded-lg bg-red-500/10 text-red-300 transition hover:bg-red-500/20" data-bundle-item-remove aria-label="Hapus dari paket">
        <x-icon name="trash" />
    </button>
</div>
