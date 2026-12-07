{{--
    Satu komentar di postingan gallery (data contoh).
    @var array{name: string, text: string, time: string, isStaff?: bool} $comment
    @var bool $isHidden  komentar lama, tampil setelah "Lihat semua komentar"
--}}
<li class="flex items-start gap-2 {{ $isHidden ? 'hidden' : '' }}" @if ($isHidden) data-gallery-hidden-comment @endif>
    <img src="https://mc-heads.net/avatar/{{ $comment['name'] }}/32" alt="" width="20" height="20" class="mt-0.5 size-5 shrink-0 rounded-sm bg-ink-700 [image-rendering:pixelated]" loading="lazy">
    <p class="min-w-0 flex-1 text-iron-200">
        <span @class(['font-bold', 'text-gold-300' => $comment['isStaff'] ?? false, 'text-white' => ! ($comment['isStaff'] ?? false)])>{{ $comment['name'] }}</span>
        {{ $comment['text'] }}
        <span class="ml-1 text-xs text-iron-500">{{ $comment['time'] }}</span>
    </p>
</li>
