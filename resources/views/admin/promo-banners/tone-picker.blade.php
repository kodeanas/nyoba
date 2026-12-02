{{--
    Pilihan warna App\BannerTone (radio bergambar swatch).
    @var string $name  badge_tone | tone
    @var string $label
    @var string|null $selected
    @var string $target  banner | badge — bagian preview yang diwarnai
--}}
<fieldset>
    <legend class="admin-label">{{ $label }}</legend>
    <div class="mt-2 flex flex-wrap gap-2">
        @foreach (\App\BannerTone::cases() as $tone)
            <label class="flex cursor-pointer items-center gap-2 rounded-lg border-2 border-white/10 bg-ink-950/50 px-3 py-2 text-sm font-semibold text-iron-200 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                <input type="radio" name="{{ $name }}" value="{{ $tone->value }}" class="sr-only" data-banner-tone-input="{{ $target }}" @checked($selected === $tone->value)>
                <span class="size-4 rounded-full border border-black/40" style="background-color: {{ $tone->swatch() }}"></span>
                {{ $tone->label() }}
            </label>
        @endforeach
    </div>
    @error($name) <p class="admin-error">{{ $message }}</p> @enderror
</fieldset>
