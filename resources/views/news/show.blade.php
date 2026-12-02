{{--
    Detail berita + like + komentar. Komentar & like memakai nickname dari gerbang store (1 akun = 1 like).
    @var \App\Models\NewsPost $post  dengan likes_count, visible_comments_count, liked_by_player
    @var \App\Models\Player|null $player
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\NewsComment> $comments
    @var string $formToken
    @var int $maxCommentLength
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\NewsPost> $morePosts
--}}
@php
    use App\Http\Requests\StoreNewsCommentRequest;
@endphp

<x-layouts.app :title="$post->title.' — Berita EvertaleMC'" active="berita">
    <article class="mx-auto max-w-3xl px-4 pt-6">
        <nav aria-label="Breadcrumb" class="text-sm">
            <ol class="flex flex-wrap items-center gap-1.5 text-iron-400">
                <li><a href="{{ route('evertalemc.news.index') }}" class="hover:text-white">Berita</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('evertalemc.news.index', ['tag' => $post->tag->value]) }}" class="hover:text-white">{{ $post->tag->label() }}</a></li>
            </ol>
        </nav>

        <header class="mt-4">
            <span class="rounded px-2 py-0.5 text-xs font-bold {{ $post->tag->badgeClass() }}">{{ $post->tag->label() }}</span>
            <h1 class="mt-3 font-display text-4xl/tight text-white sm:text-5xl/tight">{{ $post->title }}</h1>
            <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3 text-sm">
                <span class="flex items-center gap-2.5">
                    <img src="https://mc-heads.net/avatar/{{ $post->author_name }}/64" alt="" width="36" height="36" class="size-9 rounded-md bg-ink-700 [image-rendering:pixelated]">
                    <span>
                        <span class="block font-semibold text-emerald-400">{{ $post->author_name }}</span>
                        <time class="block text-xs text-iron-400" datetime="{{ $post->published_at->toIso8601String() }}">{{ $post->published_at->format('d M Y, H:i') }} WIB</time>
                    </span>
                </span>
                <span class="flex items-center gap-1.5 text-iron-400"><x-icon name="eye" /> {{ number_format($post->views_count, 0, ',', '.') }} dilihat</span>
                <a href="#komentar" class="flex items-center gap-1.5 text-iron-400 hover:text-white"><x-icon name="message" /> {{ $post->visible_comments_count }} komentar</a>
            </div>
        </header>

        @if ($post->coverUrl())
            <img src="{{ $post->coverUrl() }}" alt="" class="mt-6 aspect-video w-full rounded-2xl border border-white/10 object-cover">
        @endif

        <div class="news-content mt-6">{{ $post->bodyHtml() }}</div>

        <div id="suka" class="mt-8 flex flex-wrap items-center gap-3 border-y border-white/8 py-4 scroll-mt-6">
            <x-like-button :action="route('evertalemc.news.like', $post)" :liked="$post->liked_by_player" :count="$post->likes_count" size="lg" />
            <button type="button" data-copy="{{ route('evertalemc.news.show', $post) }}"
                class="inline-flex items-center gap-1.5 rounded-md border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-iron-200 hover:text-white">
                <x-icon name="share" class="size-5" /> <span data-copy-label>Salin link</span>
            </button>
            @unless ($player)
                <p class="text-xs text-iron-500">Masuk dengan nickname untuk menyukai berita.</p>
            @endunless
        </div>
    </article>

    {{-- ============ KOMENTAR ============ --}}
    <section id="komentar" class="mx-auto max-w-3xl scroll-mt-6 px-4 pt-10 pb-16" aria-labelledby="judul-komentar">
        <h2 id="judul-komentar" class="font-display text-3xl text-white">Komentar <span class="text-iron-500">({{ $post->visible_comments_count }})</span></h2>

        @if (session('comment_status'))
            <p class="mt-4 flex items-start gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200" role="status">
                <x-icon name="check" class="mt-0.5 size-5 shrink-0" /> {{ session('comment_status') }}
            </p>
        @endif

        @if (! $post->comments_enabled)
            <p class="card mt-5 px-5 py-4 text-sm text-iron-400">Komentar untuk berita ini ditutup.</p>
        @elseif (! $player)
            <div class="card mt-5 flex flex-col items-start gap-4 p-5 sm:flex-row sm:items-center">
                <img src="https://mc-heads.net/avatar/MHF_Question/64" alt="" width="48" height="48" class="size-12 rounded-lg bg-ink-700 [image-rendering:pixelated]">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-white">Ikut ngobrol, yuk!</p>
                    <p class="text-sm text-iron-400">Masuk pakai nickname Minecraft-mu untuk berkomentar dan menyukai.</p>
                </div>
                <a href="{{ route('evertalemc.news.sign-in', $post) }}" class="btn-block bg-gold-400 text-sm text-ink-950">Masukkan nickname <x-icon name="arrow-right" /></a>
            </div>
        @else
            <form method="POST" action="{{ route('evertalemc.news.comments.store', $post) }}" class="card mt-5 p-4 sm:p-5" novalidate data-comment-form>
                @csrf
                <input type="hidden" name="{{ StoreNewsCommentRequest::TIMESTAMP_FIELD }}" value="{{ $formToken }}">
                {{-- Jebakan bot: manusia tidak melihat kolom ini. --}}
                <div class="absolute -left-[9999px]" aria-hidden="true">
                    <label for="{{ StoreNewsCommentRequest::HONEYPOT_FIELD }}">Website</label>
                    <input id="{{ StoreNewsCommentRequest::HONEYPOT_FIELD }}" name="{{ StoreNewsCommentRequest::HONEYPOT_FIELD }}" type="text" tabindex="-1" autocomplete="off">
                </div>

                <div class="flex gap-3">
                    <img src="https://mc-heads.net/avatar/{{ $player->name }}/64" alt="" width="40" height="40" class="size-10 shrink-0 rounded-md bg-ink-700 [image-rendering:pixelated]">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span>Berkomentar sebagai <span class="font-semibold text-white">{{ $player->name }}</span></span>
                        </div>
                        <label for="body" class="sr-only">Komentar</label>
                        <textarea id="body" name="body" rows="3" maxlength="{{ $maxCommentLength }}" required data-char-count
                            class="admin-input resize-y" placeholder="Tulis komentarmu…" @error('body') aria-invalid="true" @enderror>{{ old('body') }}</textarea>
                        @error('body') <p class="admin-error" role="alert">{{ $message }}</p> @enderror
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <p class="text-xs text-iron-500">
                                <span data-char-counter>0</span>/{{ $maxCommentLength }} · Komentar berisi link ditinjau admin dulu. Jaga sopan santun ya!
                            </p>
                            <button type="submit" class="btn-block bg-gold-400 px-4 py-2 text-sm text-ink-950"><x-icon name="message" /> Kirim</button>
                        </div>
                    </div>
                </div>
            </form>
        @endif

        @if ($comments->isEmpty())
            <p class="mt-6 text-center text-sm text-iron-500">Belum ada komentar. Jadilah yang pertama!</p>
        @else
            <ol class="mt-6 space-y-3">
                @foreach ($comments as $comment)
                    <li id="komentar-{{ $comment->id }}" class="card scroll-mt-6 p-4 sm:p-5 target:border-gold-400/50">
                        <div class="flex gap-3">
                            <img src="https://mc-heads.net/avatar/{{ $comment->author_name }}/64" alt="" width="40" height="40" loading="lazy"
                                class="size-10 shrink-0 rounded-md bg-ink-700 [image-rendering:pixelated]">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="font-semibold text-white">{{ $comment->author_name }}</span>
                                    <time class="text-xs text-iron-500" datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->format('d M Y H:i') }}">{{ $comment->created_at->diffForHumans() }}</time>
                                </div>
                                <p class="mt-1 text-sm/relaxed whitespace-pre-line break-words text-iron-200">{{ $comment->body }}</p>

                                <div class="mt-2 -ml-2 flex items-center gap-1">
                                    <x-like-button :action="route('evertalemc.comments.like', $comment)" :liked="$comment->liked_by_player" :count="$comment->likes_count" />
                                    @if ($comment->player_id !== $player?->id)
                                        <form method="POST" action="{{ route('evertalemc.comments.report', $comment) }}" data-confirm-label="Laporkan" data-confirm-tone="danger" data-confirm="Laporkan komentar {{ $comment->author_name }} ke admin?">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-semibold text-iron-500 hover:bg-white/5 hover:text-red-300" title="Laporkan">
                                                <x-icon name="flag" class="size-3.5" /> <span class="max-sm:sr-only">Laporkan</span>
                                            </button>
                                        </form>
                                    @endif
                                </div>

                                @foreach ($comment->replies as $reply)
                                    <div id="komentar-{{ $reply->id }}" class="mt-3 flex gap-3 rounded-lg border-l-2 border-gold-400 bg-gold-400/5 p-3">
                                        <img src="https://mc-heads.net/avatar/{{ $reply->author_name }}/64" alt="" width="32" height="32" loading="lazy"
                                            class="size-8 shrink-0 rounded-md bg-ink-700 [image-rendering:pixelated]">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-x-2">
                                                <span class="font-semibold text-gold-200">{{ $reply->author_name }}</span>
                                                <span class="inline-flex items-center gap-1 rounded bg-gold-400 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950"><x-icon name="shield" class="size-3" /> Staff</span>
                                                <time class="text-xs text-iron-500" datetime="{{ $reply->created_at->toIso8601String() }}">{{ $reply->created_at->diffForHumans() }}</time>
                                            </div>
                                            <p class="mt-1 text-sm/relaxed whitespace-pre-line break-words text-iron-200">{{ $reply->body }}</p>
                                            <div class="mt-1 -ml-2">
                                                <x-like-button :action="route('evertalemc.comments.like', $reply)" :liked="$reply->liked_by_player" :count="$reply->likes_count" />
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
            <div class="mt-5">{{ $comments->links() }}</div>
        @endif

        @if ($morePosts->isNotEmpty())
            <div class="mt-14">
                <h2 class="font-display text-2xl text-white">Berita lainnya</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-3">
                    @foreach ($morePosts as $morePost)
                        <li>
                            <a href="{{ route('evertalemc.news.show', $morePost) }}" class="card block h-full p-4 transition hover:border-white/20">
                                <span class="rounded px-1.5 py-0.5 text-[10px] font-bold {{ $morePost->tag->badgeClass() }}">{{ $morePost->tag->label() }}</span>
                                <p class="mt-2 line-clamp-2 font-semibold text-gold-300">{{ $morePost->title }}</p>
                                <p class="mt-1 text-xs text-iron-500">{{ $morePost->published_at->diffForHumans() }}</p>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>
</x-layouts.app>
