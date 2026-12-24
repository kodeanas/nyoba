{{--
    Gallery server gaya profil Instagram: grid kotak 3 kolom (terbaru di kiri atas), filter album, klik = postingan terbuka di pop up.
    Pop up dimuat saat diklik (?partial=1). Bila halaman dibuka lewat link postingan, pop up-nya ikut dirender & langsung terbuka.
    @var \App\Models\Server $server
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\GalleryAlbum> $albums
    @var \App\Models\GalleryAlbum|null $selectedAlbum
    @var int $postCount
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\GalleryPost> $posts
    @var array<string, mixed>|null $openPost  data untuk gallery.post-dialog
--}}
@php
    use App\Models\Setting;

    $networkIconUrl = Setting::imageUrl(Setting::NETWORK_ICON);
    $galleryUrl = route('server.gallery', array_filter(['album' => $selectedAlbum?->slug, 'page' => $posts->currentPage() > 1 ? $posts->currentPage() : null]));
@endphp

<x-layouts.app :title="'Gallery — '.\App\Models\Server::current()?->name" active="gallery">
    <div class="mx-auto max-w-4xl px-4 pt-6 pb-16" data-gallery data-gallery-url="{{ $galleryUrl }}">
        {{-- Header profil ala Instagram --}}
        <header class="flex items-center gap-5 sm:gap-10 sm:px-6">
            <span class="grid size-20 shrink-0 place-items-center rounded-full bg-linear-to-tr from-gold-500 via-red-500 to-amethyst-500 p-1 sm:size-32">
                <span class="grid size-full place-items-center rounded-full bg-ink-900">
                    <img src="{{ $networkIconUrl }}" alt="" class="size-11 object-contain sm:size-18">
                </span>
            </span>
            <div class="min-w-0">
                <h1 class="flex items-center gap-2 font-display text-3xl text-white sm:text-4xl">
                    Gallery {{ $server->name }} <x-icon name="shield" class="size-5 text-gold-300" />
                </h1>
                <p class="mt-1 text-sm text-iron-200"><span class="font-bold text-white">{{ number_format($postCount, 0, ',', '.') }}</span> postingan</p>
                <p class="mt-2 max-w-md text-sm text-iron-400">Momen terbaik di {{ $server->name }}: spawn, event, build keren pemain, dan video. Yang terbaru selalu di paling atas.</p>
            </div>
        </header>

        {{-- Filter album --}}
        <nav class="-mx-4 mt-8 flex gap-2 overflow-x-auto border-t border-white/8 px-4 pt-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:justify-center sm:px-0 [&::-webkit-scrollbar]:hidden" aria-label="Filter album">
            @foreach ([null, ...$albums] as $album)
                @php $isSelected = $album?->id === $selectedAlbum?->id; @endphp
                <a href="{{ route('server.gallery', array_filter(['album' => $album?->slug])) }}" @if ($isSelected) aria-current="page" @endif
                    class="shrink-0 rounded-full border border-white/10 bg-white/5 px-4 py-1.5 text-sm font-semibold text-iron-200 transition hover:border-white/25 hover:text-white aria-[current=page]:border-gold-400 aria-[current=page]:bg-gold-400 aria-[current=page]:text-ink-950">
                    {{ $album?->name ?? 'Semua' }}
                </a>
            @endforeach
        </nav>

        {{-- Grid postingan: kotak persegi 3 kolom, terbaru di kiri atas --}}
        @if ($posts->isEmpty())
            <p class="py-14 text-center text-sm text-iron-400">{{ $selectedAlbum ? 'Belum ada postingan di album ini.' : 'Belum ada postingan. Nantikan momen seru dari server, ya!' }}</p>
        @else
            <div class="mt-4 grid grid-cols-3 gap-1 sm:gap-3">
                @foreach ($posts as $post)
                    @php $cover = $post->cover; @endphp
                    <a href="{{ route('server.gallery.show', $post) }}" class="group relative aspect-square overflow-hidden bg-ink-900 focus-visible:ring-2 focus-visible:ring-gold-300 focus-visible:outline-none sm:rounded-xl"
                        data-gallery-item data-gallery-open="gallery-post-{{ $post->id }}" aria-label="Buka postingan, {{ $post->published_at->diffForHumans() }}">
                        @if ($cover)
                            <img src="{{ $cover->thumbnailUrl() }}" alt="" loading="lazy" class="size-full object-cover">
                        @else
                            <span class="grid size-full place-items-center"><x-icon name="image" class="size-8 text-white/20" /></span>
                        @endif

                        {{-- Penanda: beberapa media / video / baru --}}
                        <span class="absolute top-2 right-2 text-white drop-shadow-[0_1px_3px_rgb(0_0_0/0.8)]" aria-hidden="true">
                            @if ($post->media_count > 1)
                                <x-icon name="copy" class="size-5" />
                            @elseif ($cover?->isVideo())
                                <x-icon name="play" class="size-5 fill-current" />
                            @endif
                        </span>
                        @if ($post->is_pinned)
                            <span class="absolute bottom-2 left-2 text-white drop-shadow-[0_1px_3px_rgb(0_0_0/0.8)]" title="Disematkan"><x-icon name="pin" class="size-4" /></span>
                        @endif
                        @if ($post->isNew())
                            <span class="absolute top-2 left-2 rounded bg-emerald-500 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950">Baru</span>
                        @endif

                        {{-- Hover: jumlah suka & komentar --}}
                        <span class="absolute inset-0 hidden items-center justify-center gap-5 bg-ink-950/55 text-sm font-bold text-white group-hover:flex">
                            <span class="flex items-center gap-1.5"><x-icon name="heart" class="size-5 fill-current" /> {{ number_format($post->likes_count, 0, ',', '.') }}</span>
                            <span class="flex items-center gap-1.5"><x-icon name="message" class="size-5 fill-current" /> {{ number_format($post->visible_comments_count, 0, ',', '.') }}</span>
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="mt-6">{{ $posts->links() }}</div>
        @endif

        {{-- Pop up postingan (dimuat saat kotak diklik) --}}
        <div data-gallery-dialogs>
            @if ($openPost)
                @include('gallery.post-dialog', [...$openPost, 'autoOpen' => true])
            @endif
        </div>
    </div>
</x-layouts.app>
