{{--
    Form tambah/ubah bagian Rules.
    @var \App\Models\RuleSection $ruleSection
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
--}}
@php
    use App\RuleSectionType;

    $selectedType = old('type', $ruleSection->type?->value ?? RuleSectionType::Rules->value);
    $rules = array_values(old('rules', $ruleSection->rules ?? []));
    if ($rules === []) {
        $rules = [['text' => '', 'punishment' => '']];
    }
@endphp

<form method="POST" action="{{ $action }}" class="max-w-3xl space-y-6" novalidate data-rule-form>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <section class="card space-y-5 p-5 sm:p-6">
        <div class="grid gap-5 sm:grid-cols-[1fr_8rem]">
            <div>
                <label for="title" class="admin-label">Judul bagian</label>
                <input id="title" name="title" type="text" value="{{ old('title', $ruleSection->title) }}" maxlength="80" required class="admin-input" placeholder="mis. Chat">
                @error('title') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="sort_order" class="admin-label">Urutan</label>
                <input id="sort_order" name="sort_order" type="number" min="0" step="1" required value="{{ old('sort_order', $ruleSection->sort_order) }}" class="admin-input">
                @error('sort_order') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <p class="admin-label">Jenis bagian</p>
            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach (RuleSectionType::cases() as $type)
                    <label class="group relative flex cursor-pointer gap-3 rounded-xl border-2 border-white/10 bg-ink-950/50 p-4 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                        <input type="radio" name="type" value="{{ $type->value }}" class="sr-only" data-rule-type @checked($selectedType === $type->value)>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-bold text-white">{{ $type->label() }}</span>
                            <span class="mt-0.5 block text-xs text-iron-400">{{ $type->description() }}</span>
                        </span>
                        <x-icon name="check" class="hidden size-5 shrink-0 text-gold-300 group-has-checked:block" />
                    </label>
                @endforeach
            </div>
            @error('type') <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        {{-- Daftar aturan --}}
        <fieldset data-rule-panel="{{ RuleSectionType::Rules->value }}" @if ($selectedType !== RuleSectionType::Rules->value) hidden disabled @endif>
            <legend class="admin-label">Aturan</legend>
            <p class="admin-hint">Nomor (1.1, 1.2, …) dibuat otomatis sesuai urutan. Sanksi yang mengandung kata "permanen" tampil merah.</p>

            <div class="mt-3 space-y-2" data-rule-list>
                @foreach ($rules as $index => $rule)
                    @include('admin.rules.rule-row', ['index' => $index, 'rule' => $rule])
                @endforeach
            </div>

            <template data-rule-template>
                @include('admin.rules.rule-row', ['index' => '__INDEX__', 'rule' => []])
            </template>

            <button type="button" class="mt-3 inline-flex items-center gap-2 rounded-lg border border-dashed border-white/20 px-3 py-2 text-sm font-semibold text-iron-200 transition hover:border-gold-400 hover:text-gold-200"
                data-rule-add data-next-index="{{ count($rules) }}">
                <x-icon name="plus" /> Tambah aturan
            </button>
            @error('rules') <p class="admin-error">{{ $message }}</p> @enderror
        </fieldset>

        {{-- Teks bebas --}}
        <fieldset data-rule-panel="{{ RuleSectionType::Text->value }}" @if ($selectedType !== RuleSectionType::Text->value) hidden disabled @endif>
            <label for="body" class="admin-label">Isi teks</label>
            <textarea id="body" name="body" rows="10" maxlength="5000" class="admin-input font-mono text-sm"
                placeholder="Paragraf biasa. Pisahkan paragraf dengan baris kosong.&#10;&#10;**Tebal**, - daftar, [teks link](https://...), `/command`"
                @error('body') aria-invalid="true" @enderror>{{ old('body', $ruleSection->body) }}</textarea>
            @error('body')
                <p class="admin-error">{{ $message }}</p>
            @else
                <p class="admin-hint">Markdown: <code class="text-iron-300">**tebal**</code>, <code class="text-iron-300">- daftar</code>, <code class="text-iron-300">[teks](https://link)</code>, <code class="text-iron-300">`/command`</code>. Baris kosong = paragraf baru.</p>
            @enderror
        </fieldset>

        <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
            <span>
                <span class="block text-sm font-semibold text-white">Tampilkan</span>
                <span class="block text-xs text-iron-400">Matikan untuk menyembunyikan bagian ini dari halaman Rules tanpa menghapusnya.</span>
            </span>
            <input type="checkbox" name="is_active" value="1" class="peer sr-only" @checked(old('is_active', $ruleSection->is_active))>
            <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
        </label>
    </section>

    <div class="flex gap-3">
        <a href="{{ route('admin.rules.index') }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
        <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
            <x-icon name="check" /> {{ $submitLabel }}
        </button>
    </div>
</form>
