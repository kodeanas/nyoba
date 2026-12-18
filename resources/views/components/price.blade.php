@props(['amount', 'old' => null, 'size' => 'md', 'from' => false])

@php
    /** Angka dari database diformat Rupiah (Rp150.000); string dipakai apa adanya. */
    $formatPrice = fn (mixed $value): mixed => is_int($value) ? \App\Rupiah::format($value) : $value;
    $amount = $formatPrice($amount);
    $old = $formatPrice($old);

    $sizes = [
        'sm' => ['text' => 'text-sm', 'old' => 'text-xs'],
        'md' => ['text' => 'text-lg', 'old' => 'text-sm'],
        'lg' => ['text' => 'text-2xl', 'old' => 'text-base'],
    ][$size];
@endphp

{{-- Harga dalam Rupiah. from = harga termurah dari beberapa pilihan ("mulai"). --}}
<span {{ $attributes->merge(['class' => 'inline-flex flex-wrap items-baseline gap-x-1.5']) }}>
    @if ($from)
        <span class="{{ $sizes['old'] }} text-iron-400">mulai</span>
    @endif
    @if ($old)
        <span class="{{ $sizes['old'] }} text-red-400 line-through">{{ $old }}</span>
    @endif
    <span class="{{ $sizes['text'] }} font-bold text-white">{{ $amount }}</span>
</span>
