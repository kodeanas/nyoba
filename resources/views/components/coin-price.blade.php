@props(['amount', 'old' => null, 'size' => 'md', 'from' => false])

@php
    /** Angka dari database diformat ribuan (1.250); string dipakai apa adanya. */
    $formatCoins = fn (mixed $value): mixed => is_int($value) ? number_format($value, 0, ',', '.') : $value;
    $amount = $formatCoins($amount);
    $old = $formatCoins($old);

    $sizes = [
        'sm' => ['icon' => 'size-3.5 text-[7px]', 'text' => 'text-sm', 'old' => 'text-xs'],
        'md' => ['icon' => 'size-5 text-[9px]', 'text' => 'text-lg', 'old' => 'text-sm'],
        'lg' => ['icon' => 'size-6 text-[11px]', 'text' => 'text-2xl', 'old' => 'text-base'],
    ][$size];
@endphp

{{-- Harga dalam Coin (mata uang website, dibeli pakai Rupiah). from = harga termurah dari beberapa pilihan ("mulai"). --}}
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5']) }}>
    @if ($from)
        <span class="{{ $sizes['old'] }} text-iron-400">mulai</span>
    @endif
    @if ($old)
        <span class="{{ $sizes['old'] }} text-red-400 line-through">{{ $old }}</span>
    @endif
    <span class="{{ $sizes['icon'] }} grid shrink-0 place-items-center rounded-full border-2 border-gold-600 bg-gold-400 font-black leading-none text-gold-800 shadow-[inset_0_-2px_0_rgb(0_0_0/0.2)]" aria-hidden="true">C</span>
    <span class="{{ $sizes['text'] }} font-bold text-white">{{ $amount }} <span class="font-semibold text-iron-300">Coin</span></span>
</span>
