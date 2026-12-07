{{--
    Gallery EvertaleMC — TAMPILAN SAJA. Semua isi di bawah data contoh statis (belum ada backend / admin).
    Filter album & lightbox berjalan di browser (resources/js/app.js → [data-gallery]).
--}}
@php
    /** Album untuk filter. */
    $albums = ['Spawn', 'Event', 'Build Pemain', 'Video'];

    /**
     * Data contoh. image = gambar asli (opsional); tanpa image tampil kotak warna album.
     * youtube = ID video YouTube (video). ratio = perbandingan kotak contoh (lebar/tinggi).
     *
     * @var list<array{type: 'photo'|'video', title: string, description?: string, album: string, player?: string, date: string, image?: string, youtube?: string, ratio?: string}> $items
     */
    $items = [
        ['type' => 'photo', 'title' => 'Spawn EvertaleMC', 'description' => 'Pemandangan spawn utama saat matahari terbenam.', 'album' => 'Spawn', 'date' => '05 Des 2026', 'image' => asset('images/banner-evertalemc.png')],
        ['type' => 'video', 'title' => 'Trailer Minecraft', 'description' => 'Contoh video YouTube yang diputar langsung di gallery.', 'album' => 'Video', 'date' => '04 Des 2026', 'youtube' => 'MmB9b5njVbA'],
        ['type' => 'photo', 'title' => 'Kastil Lunaris', 'description' => 'Kastil bertema bulan, dibangun 3 minggu.', 'album' => 'Build Pemain', 'player' => 'NalaBlu', 'date' => '03 Des 2026', 'ratio' => '3/4'],
        ['type' => 'photo', 'title' => 'Event Natal 2026', 'description' => 'Pohon natal raksasa di tengah spawn.', 'album' => 'Event', 'date' => '01 Des 2026', 'ratio' => '4/3'],
        ['type' => 'photo', 'title' => 'Desa Nelayan', 'album' => 'Build Pemain', 'player' => 'RizkyPvP', 'date' => '29 Nov 2026', 'ratio' => '1/1'],
        ['type' => 'video', 'title' => 'Highlight Vote Party', 'description' => 'Momen Vote Party ke-50.', 'album' => 'Video', 'date' => '27 Nov 2026', 'ratio' => '16/9'],
        ['type' => 'photo', 'title' => 'Portal Dunia Lain', 'album' => 'Spawn', 'date' => '25 Nov 2026', 'ratio' => '4/5'],
        ['type' => 'photo', 'title' => 'Turnamen PvP', 'description' => 'Final turnamen PvP antar clan.', 'album' => 'Event', 'date' => '22 Nov 2026', 'ratio' => '16/9'],
        ['type' => 'photo', 'title' => 'Rumah Pohon', 'album' => 'Build Pemain', 'player' => 'DewiBuilds', 'date' => '20 Nov 2026', 'ratio' => '3/4'],
        ['type' => 'photo', 'title' => 'Pasar Malam', 'description' => 'Area shop pemain di malam hari.', 'album' => 'Spawn', 'date' => '18 Nov 2026', 'ratio' => '4/3'],
        ['type' => 'photo', 'title' => 'Kapal Bajak Laut', 'album' => 'Build Pemain', 'player' => 'Kael_ID', 'date' => '15 Nov 2026', 'ratio' => '1/1'],
        ['type' => 'photo', 'title' => 'Lomba Build Halloween', 'description' => 'Juara 1 lomba build Halloween.', 'album' => 'Event', 'player' => 'FajarMC', 'date' => '31 Okt 2026', 'ratio' => '4/5'],
    ];

    /** Warna kotak contoh per album (gambar asli belum ada). */
    $albumTones = [
        'Spawn' => 'from-emerald-700/70 via-emerald-900/60 to-ink-950',
        'Event' => 'from-red-700/70 via-amethyst-900/60 to-ink-950',
        'Build Pemain' => 'from-gold-600/70 via-gold-900/60 to-ink-950',
        'Video' => 'from-slate-600/70 via-slate-800/60 to-ink-950',
    ];
    $photoCount = count(array_filter($items, fn (array $item): bool => $item['type'] === 'photo'));
    $videoCount = count($items) - $photoCount;
@endphp

<x-layouts.app title="Gallery — EvertaleMC" active="gallery">
    <div class="mx-auto max-w-6xl px-4 pt-6 pb-16" data-gallery>
        <p class="text-xs font-bold uppercase tracking-[0.25em] text-amethyst-400">EvertaleMC</p>
        <h1 class="font-display text-4xl text-white sm:text-5xl">Gallery</h1>
        <p class="mt-1 max-w-2xl text-sm text-iron-400">Momen terbaik di EvertaleMC: spawn, event, build keren pemain, dan video. {{ $photoCount }} foto · {{ $videoCount }} video.</p>

        {{-- Filter album --}}
        <div class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0 [&::-webkit-scrollbar]:hidden" role="group" aria-label="Filter album">
            @foreach (['Semua', ...$albums] as $album)
                <button type="button" data-gallery-filter="{{ $album === 'Semua' ? '' : $album }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                    class="shrink-0 rounded-full border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-iron-200 transition hover:border-white/25 hover:text-white aria-pressed:border-gold-400 aria-pressed:bg-gold-400 aria-pressed:text-ink-950">
                    {{ $album }}
                </button>
            @endforeach
        </div>

        {{-- Grid masonry --}}
        <div class="mt-6 columns-1 gap-4 sm:columns-2 lg:columns-3">
            @foreach ($items as $index => $item)
                @php
                    $isVideo = $item['type'] === 'video';
                    $thumbnail = $item['image'] ?? (isset($item['youtube']) ? "https://i.ytimg.com/vi/{$item['youtube']}/hqdefault.jpg" : null);
                    $meta = collect([$item['album'], $item['date']])->join(' · ');
                @endphp
                <figure class="mb-4 break-inside-avoid" data-gallery-item data-album="{{ $item['album'] }}">
                    <button type="button" class="group relative block w-full overflow-hidden rounded-2xl border border-white/8 bg-ink-900 text-left transition hover:border-gold-500/40 focus-visible:ring-2 focus-visible:ring-gold-300 focus-visible:outline-none"
                        data-gallery-open
                        data-type="{{ $item['type'] }}"
                        data-src="{{ $item['image'] ?? '' }}"
                        data-youtube="{{ $item['youtube'] ?? '' }}"
                        data-title="{{ $item['title'] }}"
                        data-description="{{ $item['description'] ?? '' }}"
                        data-player="{{ $item['player'] ?? '' }}"
                        data-meta="{{ $meta }}"
                        aria-label="{{ $isVideo ? 'Putar video' : 'Lihat foto' }} {{ $item['title'] }}">
                        <span class="relative block overflow-hidden" data-gallery-media>
                            @if ($thumbnail)
                                <img src="{{ $thumbnail }}" alt="" loading="lazy" class="block w-full object-cover transition duration-500 group-hover:scale-105 {{ $isVideo ? 'aspect-video' : '' }}">
                            @else
                                {{-- Kotak contoh (belum ada gambar) --}}
                                <span class="relative grid w-full place-items-center bg-linear-to-br {{ $albumTones[$item['album']] ?? $albumTones['Spawn'] }} transition duration-500 group-hover:scale-105" style="aspect-ratio: {{ $item['ratio'] ?? '4/3' }}">
                                    <span class="pixel-grid absolute inset-0 opacity-40"></span>
                                    <x-icon :name="$isVideo ? 'play' : 'image'" class="relative size-10 text-white/30" />
                                </span>
                            @endif

                            @if ($isVideo)
                                <span class="absolute inset-0 grid place-items-center bg-ink-950/20 transition group-hover:bg-ink-950/40">
                                    <span class="grid size-14 place-items-center rounded-full bg-red-600 text-white shadow-[0_8px_24px_rgb(0_0_0/0.5)] transition group-hover:scale-110">
                                        <x-icon name="play" class="size-6 translate-x-0.5 fill-current" />
                                    </span>
                                </span>
                                <span class="absolute top-3 left-3 rounded bg-ink-950/80 px-2 py-0.5 text-[11px] font-bold uppercase text-white backdrop-blur">Video</span>
                            @endif
                        </span>

                        {{-- Judul muncul di atas gambar --}}
                        <span class="absolute inset-x-0 bottom-0 bg-linear-to-t from-ink-950 via-ink-950/70 to-transparent px-4 pt-10 pb-3">
                            <span class="block truncate font-semibold text-white">{{ $item['title'] }}</span>
                            <span class="mt-0.5 flex items-center gap-1.5 text-xs text-iron-300">
                                @if (isset($item['player']))
                                    <img src="https://mc-heads.net/avatar/{{ $item['player'] }}/32" alt="" width="16" height="16" class="size-4 rounded-sm [image-rendering:pixelated]" loading="lazy">
                                    <span class="truncate">{{ $item['player'] }}</span>
                                    <span aria-hidden="true">·</span>
                                @endif
                                <span class="truncate">{{ $meta }}</span>
                            </span>
                        </span>
                    </button>
                </figure>
            @endforeach
        </div>

        <p class="hidden py-14 text-center text-sm text-iron-400" data-gallery-empty>Belum ada isi di album ini.</p>
    </div>
</x-layouts.app>
