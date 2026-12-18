@props(['buyers'])

{{-- $buyers: koleksi Player. Avatar pembeli terbaru, ukuran tetap supaya tidak melar di layar lebar. --}}
<div {{ $attributes->merge(['class' => 'card p-5']) }}>
    <h3 class="flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-gold-300"><x-icon name="users" /> Pembelian Terbaru</h3>
    @if ($buyers->isNotEmpty())
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach ($buyers as $buyer)
            <img src="https://mc-heads.net/avatar/{{ $buyer->name }}/64" alt="{{ $buyer->name }}" title="{{ $buyer->name }}" width="44" height="44"
                class="size-11 rounded-md bg-ink-700 [image-rendering:pixelated] transition hover:scale-110" loading="lazy">
        @endforeach
    </div>
    @else
        <p class="mt-3 text-sm text-iron-400">Belum ada pembelian.</p>
    @endif
</div>
