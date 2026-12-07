{{--
    Gallery EvertaleMC gaya profil Instagram (grid 3 kolom, klik = postingan terbuka) — TAMPILAN SAJA. Semua isi di bawah data contoh statis (belum ada backend / admin):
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
    $networkIconUrl = Setting::imageUrl(Setting::NETWORK_ICON);
    $postCount = count($posts);

    /** Satu media: video YouTube (thumbnail + tombol play), gambar, atau kotak contoh warna album. */
    $placeholderTone = fn (array $post): string => $albumTones[$post['album']] ?? $albumTones['Spawn'];
@endphp

<x-layouts.app title="Gallery — EvertaleMC" active="gallery">
    <div class="mx-auto max-w-4xl px-4 pt-6 pb-16" data-gallery>
        {{-- Header profil ala Instagram --}}
        <header class="flex items-center gap-5 sm:gap-10 sm:px-6">
            <span class="grid size-20 shrink-0 place-items-center rounded-full bg-linear-to-tr from-gold-500 via-red-500 to-amethyst-500 p-1 sm:size-32">
                <span class="grid size-full place-items-center rounded-full bg-ink-900">
                    <img src="{{ $networkIconUrl }}" alt="" class="size-11 object-contain sm:size-18">
                </span>
            </span>
            <div class="min-w-0">
                <h1 class="flex items-center gap-2 font-display text-3xl text-white sm:text-4xl">
                    Gallery EvertaleMC <x-icon name="shield" class="size-5 text-gold-300" />
                </h1>
                <p class="mt-1 text-sm text-iron-200"><span class="font-bold text-white">{{ $postCount }}</span> postingan</p>
                <p class="mt-2 max-w-md text-sm text-iron-400">Momen terbaik di EvertaleMC: spawn, event, build keren pemain, dan video. Yang terbaru selalu di paling atas.</p>
            </div>
        </header>

        {{-- Filter album --}}
        <div class="-mx-4 mt-8 flex gap-2 overflow-x-auto border-t border-white/8 px-4 pt-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:justify-center sm:px-0 [&::-webkit-scrollbar]:hidden" role="group" aria-label="Filter album">
            @foreach (['Semua', ...$albums] as $album)
                <button type="button" data-gallery-filter="{{ $album === 'Semua' ? '' : $album }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                    class="shrink-0 rounded-full border border-white/10 bg-white/5 px-4 py-1.5 text-sm font-semibold text-iron-200 transition hover:border-white/25 hover:text-white aria-pressed:border-gold-400 aria-pressed:bg-gold-400 aria-pressed:text-ink-950">
                    {{ $album }}
                </button>
            @endforeach
        </div>

        {{-- Grid postingan: kotak persegi 3 kolom, terbaru di kiri atas --}}
        <div class="mt-4 grid grid-cols-3 gap-1 sm:gap-3">
            @foreach ($posts as $index => $post)
                @php
                    $cover = $post['media'][0];
                    $hasManyMedia = count($post['media']) > 1;
                @endphp
                <button type="button" class="group relative aspect-square overflow-hidden bg-ink-900 focus-visible:ring-2 focus-visible:ring-gold-300 focus-visible:outline-none sm:rounded-xl"
                    data-gallery-item data-album="{{ $post['album'] }}" data-gallery-open="gallery-post-{{ $index }}"
                    aria-label="Buka postingan {{ $post['album'] }}, {{ $post['time'] }}">
                    @if ($cover['type'] === 'video' && isset($cover['youtube']))
                        <img src="https://i.ytimg.com/vi/{{ $cover['youtube'] }}/hqdefault.jpg" alt="" loading="lazy" class="size-full object-cover">
                    @elseif (isset($cover['image']))
                        <img src="{{ $cover['image'] }}" alt="" loading="lazy" class="size-full object-cover">
                    @else
                        <span class="grid size-full place-items-center bg-linear-to-br {{ $placeholderTone($post) }}">
                            <span class="pixel-grid absolute inset-0 opacity-40"></span>
                            <x-icon :name="$cover['type'] === 'video' ? 'play' : 'image'" class="relative size-8 text-white/30 sm:size-10" />
                        </span>
                    @endif

                    {{-- Penanda: beberapa media / video / baru --}}
                    <span class="absolute top-2 right-2 text-white drop-shadow-[0_1px_3px_rgb(0_0_0/0.8)]" aria-hidden="true">
                        @if ($hasManyMedia)
                            <x-icon name="copy" class="size-5" />
                        @elseif ($cover['type'] === 'video')
                            <x-icon name="play" class="size-5 fill-current" />
                        @endif
                    </span>
                    @if ($post['isNew'] ?? false)
                        <span class="absolute top-2 left-2 rounded bg-emerald-500 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950">Baru</span>
                    @endif

                    {{-- Hover: jumlah suka & komentar --}}
                    <span class="absolute inset-0 hidden items-center justify-center gap-5 bg-ink-950/55 text-sm font-bold text-white group-hover:flex">
                        <span class="flex items-center gap-1.5"><x-icon name="heart" class="size-5 fill-current" /> {{ number_format($post['likes'], 0, ',', '.') }}</span>
                        <span class="flex items-center gap-1.5"><x-icon name="message" class="size-5 fill-current" /> {{ count($post['comments']) }}</span>
                    </span>
                </button>
            @endforeach
        </div>

        <p class="hidden py-14 text-center text-sm text-iron-400" data-gallery-empty>Belum ada postingan di album ini.</p>

        {{-- Postingan terbuka: media kiri, keterangan + komentar kanan (HP: atas-bawah) --}}
        @foreach ($posts as $index => $post)
            @php $mediaCount = count($post['media']); @endphp
            <dialog id="gallery-post-{{ $index }}" data-gallery-post aria-label="Postingan {{ $post['album'] }}"
                class="m-auto max-h-[92dvh] w-[calc(100%-1.5rem)] max-w-5xl overflow-visible bg-transparent p-0 text-white backdrop:bg-ink-950/85 backdrop:backdrop-blur-sm">
                <div class="grid max-h-[92dvh] overflow-hidden rounded-2xl bg-ink-900 ring-1 ring-white/10 md:grid-cols-[minmax(0,1fr)_22rem]">
                    {{-- Media --}}
                    <div class="group/media relative bg-ink-950" data-carousel data-carousel-autoplay="false">
                        <div data-carousel-track class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" data-gallery-media>
                            @foreach ($post['media'] as $media)
                                <div class="relative aspect-square w-full shrink-0 snap-start overflow-hidden md:max-h-[92dvh]">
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
                                        <span class="grid size-full place-items-center bg-linear-to-br {{ $placeholderTone($post) }}">
                                            <span class="pixel-grid absolute inset-0 opacity-40"></span>
                                            <x-icon :name="$media['type'] === 'video' ? 'play' : 'image'" class="relative size-12 text-white/30" />
                                        </span>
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
                                @foreach ($post['media'] as $media)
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
                                    EvertaleMC <x-icon name="shield" class="size-3.5 text-gold-300" />
                                    @if ($post['isNew'] ?? false)
                                        <span class="rounded bg-emerald-500 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950">Baru</span>
                                    @endif
                                </p>
                                <p class="text-xs text-iron-400">{{ $post['album'] }}</p>
                            </div>
                            <button type="button" class="grid size-8 place-items-center rounded-full text-iron-300 hover:bg-white/10 hover:text-white" data-gallery-close aria-label="Tutup">
                                <x-icon name="x" class="size-5" />
                            </button>
                        </header>

                        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4">
                            {{-- Keterangan --}}
                            <div class="flex items-start gap-2.5">
                                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-ink-700"><img src="{{ $networkIconUrl }}" alt="" class="size-4 object-contain"></span>
                                <div class="min-w-0">
                                    <p class="text-sm text-iron-200"><span class="font-bold text-white">EvertaleMC</span> {{ $post['caption'] }}</p>
                                    @if (isset($post['player']))
                                        <p class="mt-1.5 flex items-center gap-1.5 text-xs text-iron-400">
                                            <img src="https://mc-heads.net/avatar/{{ $post['player'] }}/32" alt="" width="16" height="16" class="size-4 rounded-sm [image-rendering:pixelated]" loading="lazy">
                                            Build oleh <span class="font-semibold text-iron-200">{{ $post['player'] }}</span>
                                        </p>
                                    @endif
                                    <p class="mt-0.5 text-xs text-iron-500">{{ $post['time'] }}</p>
                                </div>
                            </div>

                            @if ($post['comments'] === [])
                                <p class="py-6 text-center text-sm text-iron-500">Belum ada komentar. Jadi yang pertama!</p>
                            @else
                                <ul class="space-y-3">
                                    @foreach ($post['comments'] as $comment)
                                        @include('gallery-comment', ['comment' => $comment])
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        <div class="border-t border-white/8 px-4 py-3">
                            <div class="flex items-center gap-4">
                                <button type="button" class="group text-iron-100 transition hover:text-white" data-gallery-like aria-pressed="false" aria-label="Suka">
                                    <x-icon name="heart" class="size-6 transition group-aria-pressed:scale-110 group-aria-pressed:fill-red-500 group-aria-pressed:text-red-500" />
                                </button>
                                <button type="button" class="text-iron-100 transition hover:text-white" data-gallery-comment-focus aria-label="Komentar">
                                    <x-icon name="message" class="size-6" />
                                </button>
                            </div>
                            <p class="mt-2 text-sm font-bold"><span data-gallery-like-count data-count="{{ $post['likes'] }}">{{ number_format($post['likes'], 0, ',', '.') }}</span> suka</p>
                            <p class="text-xs text-iron-500">{{ $post['time'] }}</p>
                        </div>

                        {{-- Tulis komentar (belum aktif: tampilan saja) --}}
                        <form class="flex items-center gap-2 border-t border-white/8 px-4 py-3" data-gallery-comment-form>
                            <label for="comment-{{ $index }}" class="sr-only">Tambahkan komentar</label>
                            <input id="comment-{{ $index }}" type="text" maxlength="300" placeholder="Tambahkan komentar…" autocomplete="off"
                                class="min-w-0 flex-1 bg-transparent text-sm text-white placeholder:text-iron-500 focus:outline-none" data-gallery-comment-input>
                            <button type="submit" class="text-sm font-bold text-gold-300 transition hover:text-gold-200">Kirim</button>
                        </form>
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
        @endforeach
    </div>
</x-layouts.app>
