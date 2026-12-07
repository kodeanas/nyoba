{{--
    Satu komentar gallery (+ balasannya bila komentar utama). Balasan ke balasan tetap menempel ke komentar utama.
    @var \App\Models\GalleryComment $comment
    @var bool $isReply
    @var bool $canReply
--}}
@php
    $canReply ??= true;
    $threadId = $comment->parent_id ?? $comment->id;
    $replies = ! $isReply && $comment->relationLoaded('replies') ? $comment->replies : collect();
@endphp

<li class="flex items-start gap-2.5" @unless ($isReply) data-comment-id="{{ $comment->id }}" @endunless>
    <img src="https://mc-heads.net/avatar/{{ $comment->author_name }}/32" alt="" width="28" height="28" @class(['shrink-0 rounded bg-ink-700 [image-rendering:pixelated]', 'size-7' => ! $isReply, 'size-6' => $isReply]) loading="lazy">
    <div class="min-w-0 flex-1">
        <p class="text-sm whitespace-pre-line break-words text-iron-200"><span @class(['font-bold', 'text-gold-300' => $comment->is_staff, 'text-white' => ! $comment->is_staff])>{{ $comment->author_name }}</span>@if ($comment->is_staff) <span class="rounded bg-gold-400 px-1 align-middle text-[9px] font-black uppercase text-ink-950">Staff</span>@endif {{ $comment->body }}</p>
        <p class="mt-0.5 flex items-center gap-3 text-xs text-iron-500">
            <time datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->format('d M Y H:i') }}">{{ $comment->created_at->diffForHumans() }}</time>
            @if ($canReply)
                <button type="button" class="font-semibold text-iron-400 hover:text-white" data-gallery-reply="{{ $threadId }}" data-author="{{ $comment->author_name }}">Balas</button>
            @endif
        </p>

        @unless ($isReply)
            <ul @class(['mt-3 space-y-3', 'hidden' => $replies->isEmpty()]) data-gallery-replies>
                @foreach ($replies as $reply)
                    @include('gallery.comment', ['comment' => $reply, 'isReply' => true, 'canReply' => $canReply])
                @endforeach
            </ul>
        @endunless
    </div>
</li>
