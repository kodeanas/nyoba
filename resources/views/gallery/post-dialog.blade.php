{{--
    Satu postingan gallery yang terbuka: media (carousel) di kiri, keterangan + komentar + like + tulis komentar di kanan (HP: atas-bawah).
    @var \App\Models\GalleryPost $post  dengan album, media, visibleComments (utama) + replies, likes_count, liked_by_player
    @var \App\Models\Player|null $player
    @var int $commentCount
    @var string $formToken
    @var bool $autoOpen
--}}
@php
    use App\Http\Requests\StoreNewsCommentRequest;
    use App\Models\GalleryComment;
    use App\Models\Setting;

    $networkIconUrl = Setting::imageUrl(Setting::NETWORK_ICON);
    $mediaCount = $post->media->count();
    $commentsOpen = $post->commentsAreOpen();
    $inputId = 'gallery-comment-'.$post->id;
@endphp

<dialog id="gallery-post-{{ $post->id }}" data-gallery-post data-post-url="{{ route('evertalemc.gallery.show', $post) }}" @if ($autoOpen ?? false) data-gallery-autoopen @endif
    aria-label="Postingan gallery"
    class="m-auto max-h-[92dvh] w-[calc(100%-1.5rem)] max-w-5xl overflow-visible bg-transparent p-0 text-white backdrop:bg-ink-950/85 backdrop:backdrop-blur-sm">
    <div class="grid max-h-[92dvh] overflow-hidden rounded-2xl bg-ink-900 ring-1 ring-white/10 md:grid-cols-[minmax(0,1fr)_22rem]">
        {{-- Media --}}
        <div class="group/media relative bg-ink-950" data-carousel data-carousel-autoplay="false">
            <div data-carousel-track class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" data-gallery-media>
                @foreach ($post->media as $media)
                    <div class="relative aspect-square w-full shrink-0 snap-start overflow-hidden md:max-h-[92dvh]">
                        @if ($media->isVideo())
                            <button type="button" class="group absolute inset-0 grid place-items-center" data-gallery-play="{{ $media->youtube_id }}" aria-label="Putar video">
                                <img src="{{ $media->imageUrl() }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
                                <span class="relative grid size-16 place-items-center rounded-full bg-red-600 text-white shadow-[0_8px_24px_rgb(0_0_0/0.5)] transition group-hover:scale-110">
                                    <x-icon name="play" class="size-7 translate-x-0.5 fill-current" />
                                </span>
                            </button>
                        @else
                            <img src="{{ $media->imageUrl() }}" alt="" @if (! $loop->first) loading="lazy" @endif class="size-full object-contain">
                        @endif
                    </div>
                @endforeach
            </div>

            <span class="pointer-events-none absolute inset-0 grid place-items-center opacity-0" data-gallery-heart aria-hidden="true">
                <x-icon name="heart" class="size-24 fill-white text-white drop-shadow-[0_8px_24px_rgb(0_0_0/0.6)]" />
            </span>

            @if ($mediaCount > 1)
                <span class="absolute top-3 right-3 rounded-full bg-ink-950/75 px-2.5 py-0.5 text-xs font-semibold text-white backdrop-blur" data-carousel-counter>1/{{ $mediaCount }}</span>
                <button type="button" data-carousel-prev aria-label="Media sebelumnya"
                    class="absolute top-1/2 left-2 grid size-7 -translate-y-1/2 place-items-center rounded-full bg-ink-950/60 text-white opacity-0 backdrop-blur transition group-hover/media:opacity-100 hover:bg-ink-950/85 focus-visible:opacity-100 max-md:opacity-100">
                    <x-icon name="chevron-down" class="size-4 rotate-90" />
                </button>
                <button type="button" data-carousel-next aria-label="Media berikutnya"
                    class="absolute top-1/2 right-2 grid size-7 -translate-y-1/2 place-items-center rounded-full bg-ink-950/60 text-white opacity-0 backdrop-blur transition group-hover/media:opacity-100 hover:bg-ink-950/85 focus-visible:opacity-100 max-md:opacity-100">
                    <x-icon name="chevron-down" class="size-4 -rotate-90" />
                </button>
                <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">
                    @foreach ($post->media as $media)
                        <button type="button" data-carousel-dot aria-label="Ke media {{ $loop->iteration }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"
                            class="size-1.5 rounded-full bg-white/40 transition aria-[current=true]:bg-white"></button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Keterangan, komentar, aksi --}}
        <div class="flex min-h-0 flex-col border-white/8 max-md:max-h-[45dvh] md:border-l">
            <header class="flex items-center gap-3 border-b border-white/8 px-4 py-3">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-linear-to-tr from-gold-500 via-red-500 to-amethyst-500 p-0.5">
                    <span class="grid size-full place-items-center rounded-full bg-ink-900"><img src="{{ $networkIconUrl }}" alt="" class="size-5 object-contain"></span>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="flex items-center gap-1.5 text-sm font-bold">
                        {{ $post->server?->name ?? 'EvertaleMC' }} <x-icon name="shield" class="size-3.5 text-gold-300" />
                        @if ($post->isNew())
                            <span class="rounded bg-emerald-500 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950">Baru</span>
                        @endif
                    </p>
                    @if ($post->album)
                        <p class="text-xs text-iron-400">{{ $post->album->name }}</p>
                    @endif
                </div>
                <button type="button" class="grid size-8 place-items-center rounded-full text-iron-300 hover:bg-white/10 hover:text-white" data-gallery-close aria-label="Tutup">
                    <x-icon name="x" class="size-5" />
                </button>
            </header>

            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4" data-gallery-scroll>
                {{-- Keterangan --}}
                <div class="flex items-start gap-2.5">
                    <span class="grid size-7 shrink-0 place-items-center rounded-full bg-ink-700"><img src="{{ $networkIconUrl }}" alt="" class="size-4 object-contain"></span>
                    <div class="min-w-0">
                        <p class="text-sm whitespace-pre-line break-words text-iron-200"><span class="font-bold text-white">{{ $post->server?->name ?? 'EvertaleMC' }}</span> {{ $post->caption }}</p>
                        @if ($post->builder_name)
                            <p class="mt-1.5 flex items-center gap-1.5 text-xs text-iron-400">
                                <img src="https://mc-heads.net/avatar/{{ $post->builder_name }}/32" alt="" width="16" height="16" class="size-4 rounded-sm [image-rendering:pixelated]" loading="lazy">
                                Build oleh <span class="font-semibold text-iron-200">{{ $post->builder_name }}</span>
                            </p>
                        @endif
                        <time class="mt-0.5 block text-xs text-iron-500" datetime="{{ $post->published_at->toIso8601String() }}" title="{{ $post->published_at->format('d M Y H:i') }}">{{ $post->published_at->diffForHumans() }}</time>
                    </div>
                </div>

                <p @class(['py-6 text-center text-sm text-iron-500', 'hidden' => $post->visibleComments->isNotEmpty()]) data-gallery-no-comments>Belum ada komentar.{{ $commentsOpen ? ' Jadi yang pertama!' : '' }}</p>
                <ul class="space-y-4" data-gallery-comments>
                    @foreach ($post->visibleComments as $comment)
                        @include('gallery.comment', ['comment' => $comment, 'isReply' => false, 'canReply' => $commentsOpen])
                    @endforeach
                </ul>
            </div>

            <div class="border-t border-white/8 px-4 py-3">
                <div class="flex items-center gap-4">
                    <form method="POST" action="{{ route('evertalemc.gallery.like', $post) }}" data-gallery-like-form>
                        @csrf
                        <button type="submit" class="group block text-iron-100 transition hover:text-white" aria-pressed="{{ $post->liked_by_player ? 'true' : 'false' }}" aria-label="Suka">
                            <x-icon name="heart" class="size-6 transition group-aria-pressed:scale-110 group-aria-pressed:fill-red-500 group-aria-pressed:text-red-500" />
                        </button>
                    </form>
                    <button type="button" class="text-iron-100 transition hover:text-white" data-gallery-comment-focus aria-label="Komentar">
                        <x-icon name="message" class="size-6" />
                    </button>
                </div>
                <p class="mt-2 text-sm font-bold"><span data-gallery-like-count>{{ number_format($post->likes_count, 0, ',', '.') }}</span> suka · {{ number_format($commentCount, 0, ',', '.') }} komentar</p>
                @if ($commentsOpen && $post->comments_close_at)
                    <p class="text-xs text-iron-500">Komentar dibuka sampai {{ $post->comments_close_at->translatedFormat('d M Y H:i') }}</p>
                @endif
            </div>

            {{-- Tulis komentar --}}
            @if (! $commentsOpen)
                <p class="flex items-center gap-2 border-t border-white/8 px-4 py-3 text-sm text-iron-400"><x-icon name="ban" class="size-4" /> Komentar untuk postingan ini sudah ditutup.</p>
            @elseif ($player === null)
                <a href="{{ route('evertalemc.gallery.sign-in', $post) }}" class="flex items-center justify-between gap-2 border-t border-white/8 px-4 py-3 text-sm text-iron-300 transition hover:text-white">
                    Masukkan nickname untuk like & komentar <x-icon name="arrow-right" class="size-4 text-gold-300" />
                </a>
            @else
                <form method="POST" action="{{ route('evertalemc.gallery.comments.store', $post) }}" class="border-t border-white/8 px-4 py-3" novalidate data-gallery-comment-form>
                    @csrf
                    <input type="hidden" name="{{ StoreNewsCommentRequest::TIMESTAMP_FIELD }}" value="{{ $formToken }}">
                    <input type="hidden" name="parent_id" value="" data-gallery-parent-input>
                    <div class="sr-only" aria-hidden="true">
                        <label for="{{ $inputId }}-website">Website</label>
                        <input id="{{ $inputId }}-website" name="{{ StoreNewsCommentRequest::HONEYPOT_FIELD }}" type="text" tabindex="-1" autocomplete="off">
                    </div>
                    <p class="mb-2 hidden items-center justify-between gap-2 rounded-md bg-white/5 px-2.5 py-1.5 text-xs text-iron-300" data-gallery-replying>
                        <span>Membalas <span class="font-bold text-white" data-gallery-replying-name></span></span>
                        <button type="button" class="text-iron-400 hover:text-white" data-gallery-reply-cancel aria-label="Batal membalas"><x-icon name="x" class="size-4" /></button>
                    </p>
                    <div class="flex items-center gap-2">
                        <img src="https://mc-heads.net/avatar/{{ $player->name }}/32" alt="" width="24" height="24" class="size-6 shrink-0 rounded [image-rendering:pixelated]" title="Berkomentar sebagai {{ $player->name }}">
                        <label for="{{ $inputId }}" class="sr-only">Tambahkan komentar</label>
                        <input id="{{ $inputId }}" name="body" type="text" maxlength="{{ GalleryComment::MAX_LENGTH }}" placeholder="Tambahkan komentar sebagai {{ $player->name }}…" autocomplete="off" required
                            class="min-w-0 flex-1 bg-transparent text-sm text-white placeholder:text-iron-500 focus:outline-none" data-gallery-comment-input>
                        <button type="submit" class="text-sm font-bold text-gold-300 transition hover:text-gold-200 disabled:opacity-40">Kirim</button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    {{-- Pindah ke postingan lain (desktop) --}}
    <button type="button" data-gallery-prev aria-label="Postingan sebelumnya"
        class="absolute top-1/2 -left-16 hidden size-12 -translate-y-1/2 place-items-center text-white/60 transition hover:text-white lg:grid">
        <x-icon name="chevron-down" class="size-9 rotate-90" />
    </button>
    <button type="button" data-gallery-next aria-label="Postingan berikutnya"
        class="absolute top-1/2 -right-16 hidden size-12 -translate-y-1/2 place-items-center text-white/60 transition hover:text-white lg:grid">
        <x-icon name="chevron-down" class="size-9 -rotate-90" />
    </button>
</dialog>
