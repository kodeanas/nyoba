@props(['effects' => '', 'server' => null])

{{--
    Video latar (hero). Poster tampil seketika; video baru diunduh setelah halaman selesai dimuat, lalu muncul memudar.
    Tidak diputar saat mode hemat data / kurangi animasi, dan berhenti saat tidak terlihat (app.js → [data-background-video]).
    Letakkan di dalam wadah yang punya position (absolute/relative) dan overflow-hidden.
    $effects: kelas tambahan untuk poster & video, mis. "scale-105 blur-[3px]".
    $server: bila server punya background hero sendiri (Global Setting → Server → Tampilan), gambar/video itu yang dipakai.
--}}
@php
    /** @var \App\Models\Server|null $server */
    $isCustom = $server?->hasCustomHero() ?? false;
    $posterUrl = $isCustom ? $server->heroImageUrl() : asset('videos/hero-poster.webp');
    $videoSources = $isCustom
        ? array_filter([$server->heroVideoUrl() => str_ends_with((string) $server->hero_video_path, '.webm') ? 'video/webm' : 'video/mp4'], fn (string $type, ?string $url): bool => filled($url), ARRAY_FILTER_USE_BOTH)
        : [asset('videos/hero.mp4') => 'video/mp4', asset('videos/hero.webm') => 'video/webm'];
@endphp

@if ($posterUrl)
    <img src="{{ $posterUrl }}" alt="" fetchpriority="high" class="absolute inset-0 size-full object-cover {{ $effects }}">
@endif
@if ($videoSources !== [])
    <video class="absolute inset-0 size-full object-cover opacity-0 transition-opacity duration-700 data-playing:opacity-100 motion-reduce:hidden {{ $effects }}"
        muted loop playsinline preload="none" aria-hidden="true" data-background-video>
        @foreach ($videoSources as $videoUrl => $videoType)
            <source src="{{ $videoUrl }}" type="{{ $videoType }}">
        @endforeach
    </video>
@endif
