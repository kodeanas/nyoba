@props(['name'])

{{-- Pemain dengan belanja terbanyak bulan ini (avatar dari skin via mc-heads.net). --}}
<div {{ $attributes->merge(['class' => 'card p-5']) }}>
    <h3 class="flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-gold-300"><x-icon name="trophy" /> Top Customer</h3>
    <div class="mt-3 flex items-center gap-3">
        <span class="relative shrink-0">
            <img src="https://mc-heads.net/avatar/{{ $name }}/64" alt="Skin {{ $name }}" width="56" height="56"
                class="size-14 rounded-md border-2 border-gold-400 [image-rendering:pixelated]" loading="lazy">
            <x-icon name="crown" class="absolute -top-2.5 -right-2 size-5 rotate-12 fill-gold-400 text-gold-600" />
        </span>
        <div>
            <p class="text-lg font-bold text-white">{{ $name }}</p>
            <p class="text-xs text-iron-400">Belanja terbanyak bulan ini.</p>
        </div>
    </div>
</div>
