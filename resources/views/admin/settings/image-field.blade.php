{{--
    Upload gambar di Global Setting (logo network / logo server) dengan preview (JS: [data-image-upload]).
    @var string $name  nama input file
    @var string $label
    @var string|null $currentUrl
    @var string $hint  saran ukuran
    @var string|null $resetName  nama checkbox "kembalikan ke logo bawaan" (opsional)
    @var string|null $resetLabel  teks checkbox reset (default: Kembalikan ke logo bawaan)
    @var string $previewClass  ukuran kotak preview
--}}
<div data-image-upload>
    <span class="admin-label">{{ $label }}</span>
    <div class="mt-2 flex flex-col gap-3 sm:flex-row sm:items-center">
        <span class="grid shrink-0 place-items-center overflow-hidden rounded-lg border border-white/10 bg-ink-950 bg-[repeating-conic-gradient(rgb(255_255_255/0.04)_0_25%,transparent_0_50%)] bg-size-[16px_16px] p-2 {{ $previewClass ?? 'h-24 w-56' }}">
            <img src="{{ $currentUrl }}" alt="" data-image-preview @class(['max-h-full max-w-full object-contain', 'hidden' => ! $currentUrl])>
            <x-icon name="image" data-image-placeholder @class(['size-6 text-iron-500', 'hidden' => $currentUrl]) />
        </span>
        <div class="min-w-0 flex-1 space-y-2">
            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                <x-icon name="image" /> Ganti gambar
                <input name="{{ $name }}" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only" data-image-input @error($name) aria-invalid="true" @enderror>
            </label>
            <p class="text-xs text-iron-400" data-image-filename>{{ $hint }}</p>
            @if ($resetName ?? null)
                <label class="flex cursor-pointer items-center gap-2 text-xs text-iron-300">
                    <input type="checkbox" name="{{ $resetName }}" value="1" class="size-4 rounded border-white/20 bg-ink-950 accent-gold-400" data-image-remove>
                    {{ $resetLabel ?? 'Kembalikan ke logo bawaan' }}
                </label>
            @endif
        </div>
    </div>
    @error($name) <p class="admin-error">{{ $message }}</p> @enderror
</div>
