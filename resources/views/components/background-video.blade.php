@props(['effects' => ''])

{{--
    Video latar (hero). Poster tampil seketika; video baru diunduh setelah halaman selesai dimuat, lalu muncul memudar.
    Tidak diputar saat mode hemat data / kurangi animasi, dan berhenti saat tidak terlihat (app.js → [data-background-video]).
    Letakkan di dalam wadah yang punya position (absolute/relative) dan overflow-hidden.
    $effects: kelas tambahan untuk poster & video, mis. "scale-105 blur-[3px]".
--}}
<img src="{{ asset('videos/hero-poster.webp') }}" alt="" fetchpriority="high" class="absolute inset-0 size-full object-cover {{ $effects }}">
<video class="absolute inset-0 size-full object-cover opacity-0 transition-opacity duration-700 data-playing:opacity-100 motion-reduce:hidden {{ $effects }}"
    muted loop playsinline preload="none" aria-hidden="true" data-background-video>
    <source src="{{ asset('videos/hero.mp4') }}" type="video/mp4">
    <source src="{{ asset('videos/hero.webm') }}" type="video/webm">
</video>
