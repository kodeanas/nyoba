{{--
    Satu komentar di postingan gallery (data contoh).
    @var array{name: string, text: string, time: string, isStaff?: bool} $comment
--}}
<li class="flex items-start gap-2.5">
    <img src="https://mc-heads.net/avatar/{{ $comment['name'] }}/32" alt="" width="28" height="28" class="size-7 shrink-0 rounded bg-ink-700 [image-rendering:pixelated]" loading="lazy">
    <div class="min-w-0 flex-1">
        <p class="text-sm text-iron-200">
            <span @class(['font-bold', 'text-gold-300' => $comment['isStaff'] ?? false, 'text-white' => ! ($comment['isStaff'] ?? false)])>{{ $comment['name'] }}</span>
            {{ $comment['text'] }}
        </p>
        <p class="mt-0.5 text-xs text-iron-500">{{ $comment['time'] }}</p>
    </div>
</li>
