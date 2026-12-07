{{--
    Gallery EvertaleMC gaya feed Instagram — TAMPILAN SAJA. Semua isi di bawah data contoh statis (belum ada backend / admin):
    like & komentar belum tersimpan. Interaksi di resources/js/app.js → [data-gallery].
--}}
@php
    use App\Models\Setting;

    /** Album untuk filter. */
    $albums = ['Spawn', 'Event', 'Build Pemain', 'Video'];

    /**
     * Data contoh, urut terbaru dulu. media: 1–10 foto/video per postingan (digeser seperti carousel IG).
     * Foto tanpa image tampil kotak warna album; video memakai ID YouTube.
     *
     * @var list<array{album: string, caption: string, player?: string, time: string, isNew?: bool, likes: int, media: list<array{type: 'photo'|'video', image?: string, youtube?: string}>, comments: list<array{name: string, text: string, time: string, isStaff?: bool}>}> $posts
     */
    $posts = [
        [
            'album' => 'Event', 'time' => '2 jam lalu', 'isNew' => true, 'likes' => 48,
            'caption' => 'Pohon natal raksasa sudah berdiri di spawn! 🎄 Event Natal 2026 mulai minggu depan, siapkan inventory kalian.',
            'media' => [['type' => 'photo'], ['type' => 'photo'], ['type' => 'photo']],
            'comments' => [
                ['name' => 'NalaBlu', 'text' => 'Gede banget pohonnya 😭', 'time' => '1j'],
                ['name' => 'RizkyPvP', 'text' => 'Hadiahnya apa min?', 'time' => '1j'],
                ['name' => 'EvertaleMC', 'text' => 'Rahasia dulu, pantau Discord ya!', 'time' => '45m', 'isStaff' => true],
                ['name' => 'DewiBuilds', 'text' => 'Ikut lomba build lagi gak nih?', 'time' => '20m'],
            ],
        ],
        [
            'album' => 'Video', 'time' => '1 hari lalu', 'isNew' => true, 'likes' => 112,
            'caption' => 'Contoh video YouTube: langsung diputar di dalam postingan tanpa keluar dari website.',
            'media' => [['type' => 'video', 'youtube' => 'MmB9b5njVbA']],
            'comments' => [
                ['name' => 'Kael_ID', 'text' => 'Nostalgia banget', 'time' => '20j'],
            ],
        ],
        [
            'album' => 'Build Pemain', 'player' => 'NalaBlu', 'time' => '3 hari lalu', 'likes' => 87,
            'caption' => 'Kastil Lunaris karya NalaBlu, dibangun 3 minggu full survival. Geser untuk lihat bagian dalamnya!',
            'media' => [['type' => 'photo'], ['type' => 'photo']],
            'comments' => [
                ['name' => 'FajarMC', 'text' => 'Detail interiornya gila', 'time' => '2h'],
                ['name' => 'AyuChan', 'text' => 'Boleh main ke sana?', 'time' => '2h'],
            ],
        ],
        [
            'album' => 'Spawn', 'time' => '5 hari lalu', 'likes' => 64,
            'caption' => 'Spawn baru EvertaleMC sudah dibuka. Selamat datang para petualang!',
            'media' => [['type' => 'photo', 'image' => asset('images/banner-evertalemc.png')]],
            'comments' => [],
        ],
        [
            'album' => 'Event', 'time' => '2 minggu lalu', 'likes' => 135,
            'caption' => 'Final turnamen PvP antar clan. Selamat untuk clan Naga Hitam sebagai juara! 🏆',
            'media' => [['type' => 'photo'], ['type' => 'video'], ['type' => 'photo']],
            'comments' => [
                ['name' => 'RafiGG', 'text' => 'GG semua!', 'time' => '1mg'],
            ],
        ],
    ];

    /** Warna kotak contoh per album (gambar asli belum ada). */
    $albumTones = [
        'Spawn' => 'from-emerald-700/70 via-emerald-900/60 to-ink-950',
        'Event' => 'from-red-700/70 via-amethyst-900/60 to-ink-950',
        'Build Pemain' => 'from-gold-600/70 via-gold-900/60 to-ink-950',
        'Video' => 'from-slate-600/70 via-slate-800/60 to-ink-950',
    ];
    $visibleCommentCount = 2;
    $networkIconUrl = Setting::imageUrl(Setting::NETWORK_ICON);
@endphp

<x-layouts.app title="Gallery — EvertaleMC" active="gallery">
    <div class="mx-auto max-w-xl px-4 pt-6 pb-16" data-gallery>
        <p class="text-xs font-bold uppercase tracking-[0.25em] text-amethyst-400">EvertaleMC</p>
        <h1 class="font-display text-4xl text-white sm:text-5xl">Gallery</h1>
        <p class="mt-1 text-sm text-iron-400">Momen terbaik di EvertaleMC: spawn, event, build keren pemain, dan video. Yang terbaru selalu di paling atas.</p>

        {{-- Filter album --}}
        <div class="-mx-4 mt-5 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="group" aria-label="Filter album">
            @foreach (['Semua', ...$albums] as $album)
                <button type="button" data-gallery-filter="{{ $album === 'Semua' ? '' : $album }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                    class="shrink-0 rounded-full border border-white/10 bg-white/5 px-4 py-1.5 text-sm font-semibold text-iron-200 transition hover:border-white/25 hover:text-white aria-pressed:border-gold-400 aria-pressed:bg-gold-400 aria-pressed:text-ink-950">
                    {{ $album }}
                </button>
            @endforeach
        </div>

        {{-- Feed postingan --}}
        <div class="mt-6 space-y-6">
            @foreach ($posts as $postIndex => $post)
                @php
                    $mediaCount = count($post['media']);
                    $hiddenComments = array_slice($post['comments'], 0, max(count($post['comments']) - $visibleCommentCount, 0));
                    $latestComments = array_slice($post['comments'], -$visibleCommentCount);
                @endphp
                <article class="card overflow-hidden" data-gallery-item data-album="{{ $post['album'] }}" aria-label="Postingan {{ $post['album'] }}, {{ $post['time'] }}">
                    {{-- Header akun --}}
                    <header class="flex items-center gap-3 px-4 py-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-linear-to-tr from-gold-500 via-red-500 to-amethyst-500 p-0.5">
                            <span class="grid size-full place-items-center rounded-full bg-ink-900">
                                <img src="{{ $networkIconUrl }}" alt="" class="size-6 object-contain">
                            </span>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="flex items-center gap-1.5 text-sm font-bold text-white">
                                EvertaleMC
                                <x-icon name="shield" class="size-3.5 text-gold-300" />
                                @if ($post['isNew'] ?? false)
                                    <span class="rounded bg-emerald-500 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950">Baru</span>
                                @endif
                            </p>
                            <p class="text-xs text-iron-400">{{ $post['album'] }} · {{ $post['time'] }}</p>
                        </div>
                    </header>

                    {{-- Media: carousel geser (pakai [data-carousel] yang sudah ada) --}}
                    <div class="relative bg-ink-950" data-carousel data-carousel-autoplay="false">
                        <div data-carousel-track class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" data-gallery-media>
                            @foreach ($post['media'] as $media)
                                <div class="relative aspect-square w-full shrink-0 snap-start overflow-hidden" data-gallery-slide>
                                    @if ($media['type'] === 'video' && isset($media['youtube']))
                                        <button type="button" class="group absolute inset-0 grid place-items-center" data-gallery-play="{{ $media['youtube'] }}" aria-label="Putar video">
                                            <img src="https://i.ytimg.com/vi/{{ $media['youtube'] }}/hqdefault.jpg" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
                                            <span class="relative grid size-16 place-items-center rounded-full bg-red-600 text-white shadow-[0_8px_24px_rgb(0_0_0/0.5)] transition group-hover:scale-110">
                                                <x-icon name="play" class="size-7 translate-x-0.5 fill-current" />
                                            </span>
                                        </button>
                                    @elseif (isset($media['image']))
                                        <img src="{{ $media['image'] }}" alt="" loading="lazy" class="size-full object-cover">
                                    @else
                                        {{-- Kotak contoh (belum ada gambar) --}}
                                        <span class="grid size-full place-items-center bg-linear-to-br {{ $albumTones[$post['album']] ?? $albumTones['Spawn'] }}">
                                            <span class="pixel-grid absolute inset-0 opacity-40"></span>
                                            <x-icon :name="$media['type'] === 'video' ? 'play' : 'image'" class="relative size-12 text-white/30" />
                                        </span>
                                    @endif
                                    @if ($media['type'] === 'video')
                                        <span class="pointer-events-none absolute top-3 left-3 rounded bg-ink-950/80 px-2 py-0.5 text-[11px] font-bold uppercase text-white backdrop-blur">Video</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        {{-- Animasi hati saat klik dua kali --}}
                        <span class="pointer-events-none absolute inset-0 grid place-items-center opacity-0" data-gallery-heart aria-hidden="true">
                            <x-icon name="heart" class="size-24 fill-white text-white drop-shadow-[0_8px_24px_rgb(0_0_0/0.6)]" />
                        </span>

                        @if ($mediaCount > 1)
                            <span class="absolute top-3 right-3 rounded-full bg-ink-950/75 px-2.5 py-0.5 text-xs font-semibold text-white backdrop-blur" data-carousel-counter data-total="{{ $mediaCount }}">1/{{ $mediaCount }}</span>
                            <button type="button" data-carousel-prev aria-label="Foto sebelumnya"
                                class="absolute top-1/2 left-2 hidden size-8 -translate-y-1/2 place-items-center rounded-full bg-white/80 text-ink-950 shadow transition hover:bg-white sm:grid">
                                <x-icon name="arrow-right" class="size-4 rotate-180" />
                            </button>
                            <button type="button" data-carousel-next aria-label="Foto berikutnya"
                                class="absolute top-1/2 right-2 hidden size-8 -translate-y-1/2 place-items-center rounded-full bg-white/80 text-ink-950 shadow transition hover:bg-white sm:grid">
                                <x-icon name="arrow-right" class="size-4" />
                            </button>
                            <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">
                                @foreach ($post['media'] as $media)
                                    <button type="button" data-carousel-dot aria-label="Ke media {{ $loop->iteration }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"
                                        class="size-1.5 rounded-full bg-white/40 transition aria-[current=true]:bg-white"></button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- Aksi --}}
                    <div class="px-4 pt-3 pb-4">
                        <div class="flex items-center gap-4">
                            <button type="button" class="group flex items-center gap-1.5 text-iron-100 transition hover:text-white" data-gallery-like aria-pressed="false" aria-label="Suka">
                                <x-icon name="heart" class="size-6 transition group-aria-pressed:scale-110 group-aria-pressed:fill-red-500 group-aria-pressed:text-red-500" />
                            </button>
                            <button type="button" class="text-iron-100 transition hover:text-white" data-gallery-comment-focus aria-label="Komentar">
                                <x-icon name="message" class="size-6" />
                            </button>
                        </div>
                        <p class="mt-2 text-sm font-bold text-white"><span data-gallery-like-count data-count="{{ $post['likes'] }}">{{ number_format($post['likes'], 0, ',', '.') }}</span> suka</p>

                        {{-- Keterangan --}}
                        <p class="mt-1 text-sm text-iron-200"><span class="font-bold text-white">EvertaleMC</span> {{ $post['caption'] }}</p>
                        @if (isset($post['player']))
                            <p class="mt-1.5 flex items-center gap-1.5 text-xs text-iron-400">
                                <img src="https://mc-heads.net/avatar/{{ $post['player'] }}/32" alt="" width="16" height="16" class="size-4 rounded-sm [image-rendering:pixelated]" loading="lazy">
                                Build oleh <span class="font-semibold text-iron-200">{{ $post['player'] }}</span>
                            </p>
                        @endif

                        {{-- Komentar: 2 terbaru, sisanya dibuka lewat "Lihat semua" --}}
                        @if ($post['comments'] !== [])
                            @if ($hiddenComments !== [])
                                <button type="button" class="mt-2 text-sm text-iron-400 hover:text-iron-200" data-gallery-comments-toggle>Lihat semua {{ count($post['comments']) }} komentar</button>
                            @endif
                            <ul class="mt-1.5 space-y-1 text-sm" data-gallery-comments>
                                @foreach ($hiddenComments as $comment)
                                    @include('gallery-comment', ['comment' => $comment, 'isHidden' => true])
                                @endforeach
                                @foreach ($latestComments as $comment)
                                    @include('gallery-comment', ['comment' => $comment, 'isHidden' => false])
                                @endforeach
                            </ul>
                        @endif

                        {{-- Tulis komentar (belum aktif: tampilan saja) --}}
                        <form class="mt-3 flex items-center gap-2 border-t border-white/8 pt-3" data-gallery-comment-form>
                            <label for="comment-{{ $postIndex }}" class="sr-only">Tambahkan komentar</label>
                            <input id="comment-{{ $postIndex }}" type="text" maxlength="300" placeholder="Tambahkan komentar…" autocomplete="off"
                                class="min-w-0 flex-1 bg-transparent text-sm text-white placeholder:text-iron-500 focus:outline-none" data-gallery-comment-input>
                            <button type="submit" class="text-sm font-bold text-gold-300 transition hover:text-gold-200">Kirim</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>

        <p class="hidden py-14 text-center text-sm text-iron-400" data-gallery-empty>Belum ada postingan di album ini.</p>
    </div>
</x-layouts.app>
