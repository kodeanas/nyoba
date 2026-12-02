{{--
    Pilihan warna hex (type_attributes[color]) dengan color picker + input teks yang saling sinkron.
    @var string $id
    @var string|null $value
--}}
<div>
    <label for="{{ $id }}" class="admin-label">Warna</label>
    <div class="mt-2 flex gap-2" data-color-field>
        <input type="color" value="{{ preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) ? $value : '#ffffff' }}" aria-label="Pilih warna"
            class="h-[42px] w-12 shrink-0 cursor-pointer rounded-lg border border-white/10 bg-ink-950 p-1" data-color-picker>
        <input id="{{ $id }}" name="type_attributes[color]" type="text" value="{{ $value }}" maxlength="7"
            class="admin-input mt-0 font-mono" placeholder="#f8d045" data-color-text @error('type_attributes.color') aria-invalid="true" @enderror>
    </div>
    @error('type_attributes.color') <p class="admin-error">{{ $message }}</p> @enderror
</div>
