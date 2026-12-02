@props(['action', 'liked' => false, 'count' => 0, 'size' => 'sm'])

{{--
    Tombol suka (1 akun = 1 like). Tanpa JS: form biasa. Dengan JS ([data-like-form] di app.js): tanpa reload.
--}}
<form method="POST" action="{{ $action }}" data-like-form {{ $attributes }}>
    @csrf
    <button type="submit" aria-pressed="{{ $liked ? 'true' : 'false' }}" title="{{ $liked ? 'Batal suka' : 'Suka' }}"
        @class([
            'group inline-flex items-center gap-1.5 rounded-md font-semibold transition aria-pressed:text-red-400',
            'px-2 py-1 text-xs text-iron-400 hover:bg-white/5 hover:text-white' => $size === 'sm',
            'border border-white/10 bg-white/5 px-4 py-2 text-sm text-iron-200 hover:border-red-400/50 hover:text-white aria-pressed:border-red-400/50 aria-pressed:bg-red-500/10' => $size === 'lg',
        ])>
        <x-icon name="heart" @class(['group-aria-pressed:fill-current', 'size-3.5' => $size === 'sm', 'size-5' => $size === 'lg']) />
        <span data-like-count>{{ $count }}</span>
        <span class="sr-only">suka</span>
    </button>
</form>
