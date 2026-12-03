{{--
    Satu baris aturan: isi aturan + sanksi (opsional). Nomor tampil otomatis lewat CSS counter.
    @var int|string $index  angka, atau "__INDEX__" di <template> (diganti JS)
    @var array{text?: string|null, punishment?: string|null} $rule
--}}
<div class="grid gap-2 rounded-xl border border-white/10 bg-ink-950/50 p-3 sm:grid-cols-[2rem_1fr_12rem_auto] sm:items-start" data-rule-row>
    <span class="hidden pt-2.5 font-mono text-xs text-iron-500 sm:block" data-rule-number></span>
    <div class="min-w-0">
        <label class="sr-only" for="rules_{{ $index }}_text">Isi aturan</label>
        <textarea id="rules_{{ $index }}_text" name="rules[{{ $index }}][text]" rows="2" maxlength="500" placeholder="mis. Jangan spam, flood, atau full caps."
            class="admin-input mt-0 resize-y" @error("rules.{$index}.text") aria-invalid="true" @enderror>{{ $rule['text'] ?? '' }}</textarea>
        @error("rules.{$index}.text") <p class="admin-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label class="sr-only" for="rules_{{ $index }}_punishment">Sanksi</label>
        <input id="rules_{{ $index }}_punishment" name="rules[{{ $index }}][punishment]" type="text" maxlength="80" value="{{ $rule['punishment'] ?? '' }}"
            placeholder="Sanksi (opsional)" class="admin-input mt-0" @error("rules.{$index}.punishment") aria-invalid="true" @enderror>
        @error("rules.{$index}.punishment") <p class="admin-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex justify-end gap-1">
        <button type="button" class="grid size-10 place-items-center rounded-lg bg-white/5 text-iron-300 transition hover:bg-white/10 hover:text-white" data-rule-move="up" aria-label="Naikkan aturan">
            <x-icon name="chevron-down" class="rotate-180" />
        </button>
        <button type="button" class="grid size-10 place-items-center rounded-lg bg-white/5 text-iron-300 transition hover:bg-white/10 hover:text-white" data-rule-move="down" aria-label="Turunkan aturan">
            <x-icon name="chevron-down" />
        </button>
        <button type="button" class="grid size-10 place-items-center rounded-lg bg-red-500/10 text-red-300 transition hover:bg-red-500/20" data-rule-remove aria-label="Hapus aturan">
            <x-icon name="trash" />
        </button>
    </div>
</div>
