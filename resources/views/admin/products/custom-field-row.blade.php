{{--
    Satu baris isian form produk custom (nama, jenis, wajib/opsional, contoh).
    @var int|string $index  angka, atau "__INDEX__" di <template> (diganti JS)
    @var array<string, mixed> $field
    @var list<\App\CustomFieldType> $fieldTypes
--}}
<div class="grid gap-3 rounded-xl border border-white/10 bg-ink-950/50 p-3 sm:grid-cols-[1fr_9rem_auto] sm:items-start" data-custom-field-row>
    <div class="min-w-0">
        <label class="sr-only" for="custom_fields_{{ $index }}_label">Nama isian</label>
        <input id="custom_fields_{{ $index }}_label" name="custom_fields[{{ $index }}][label]" type="text" maxlength="40" value="{{ $field['label'] ?? '' }}"
            placeholder="Nama isian, mis. Teks tag" class="admin-input mt-0" @error("custom_fields.{$index}.label") aria-invalid="true" @enderror>
        <label class="sr-only" for="custom_fields_{{ $index }}_placeholder">Contoh isian</label>
        <input id="custom_fields_{{ $index }}_placeholder" name="custom_fields[{{ $index }}][placeholder]" type="text" maxlength="60" value="{{ $field['placeholder'] ?? '' }}"
            placeholder="Contoh isian (opsional), mis. [Sultan]" class="admin-input mt-2 text-xs">
        @error("custom_fields.{$index}.label") <p class="admin-error">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="sr-only" for="custom_fields_{{ $index }}_type">Jenis isian</label>
        <select id="custom_fields_{{ $index }}_type" name="custom_fields[{{ $index }}][type]" class="admin-input mt-0">
            @foreach ($fieldTypes as $fieldType)
                <option value="{{ $fieldType->value }}" @selected(($field['type'] ?? null) === $fieldType->value)>{{ $fieldType->label() }}</option>
            @endforeach
        </select>
        <label class="mt-2 flex cursor-pointer items-center gap-2 text-xs text-iron-300">
            <input type="hidden" name="custom_fields[{{ $index }}][required]" value="0">
            <input type="checkbox" name="custom_fields[{{ $index }}][required]" value="1" class="size-4 accent-gold-400" @checked(filter_var($field['required'] ?? false, FILTER_VALIDATE_BOOLEAN))>
            Wajib diisi
        </label>
    </div>

    <button type="button" class="grid size-10 place-items-center justify-self-end rounded-lg bg-red-500/10 text-red-300 transition hover:bg-red-500/20" data-custom-field-remove aria-label="Hapus isian">
        <x-icon name="trash" />
    </button>
</div>
