@props(['title' => 'Evertale Network', 'active' => 'beranda'])

@php
    use App\Models\Server;
    use App\Models\Setting;

    /** Logo, profil server, dan sosial media diatur di Global Setting. */
    $siteServer = Server::current();
    /** Ikon & warna utama bisa diatur per server (Global Setting → Server → Tampilan); kosong = bawaan network. */
    $networkIconUrl = $siteServer?->iconUrl() ?? Setting::imageUrl(Setting::NETWORK_ICON);
    $siteTheme = $siteServer?->theme();
    $socialLinks = Setting::socialLinks();
    $footerVoteSites = $siteServer?->voteSites()->active()->ordered()->limit(3)->get() ?? collect();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-pt-20">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title }}</title>
        <link rel="icon" href="{{ $networkIconUrl }}">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @if ($siteTheme)
            <style>{!! $siteTheme->toCss() !!}</style>
        @endif

        {{-- Transisi pindah halaman (hanya situs publik). Gaya animasinya di app.css → "Transisi pindah halaman". --}}
        <style>@view-transition { navigation: auto; }</style>
    </head>
    <body class="min-h-screen">
        <x-maintenance-notice />
        <div class="page-backdrop relative isolate">
            <div class="pixel-grid pointer-events-none absolute inset-0 -z-10"></div>

            {{-- Navbar: 4 menu utama + dropdown Info + indikator online. Menu aktif dari prop $active. --}}
            @php
                $navItems = [
                    ['key' => 'beranda', 'icon' => 'home', 'label' => 'Beranda', 'url' => route('server.home')],
                    ['key' => 'store', 'icon' => 'basket', 'label' => 'Store', 'url' => route('server.store')],
                    ['key' => 'berita', 'icon' => 'newspaper', 'label' => 'Berita', 'url' => route('server.news.index')],
                    ['key' => 'vote', 'icon' => 'vote', 'label' => 'Vote', 'url' => route('server.vote')],
                ];

                /** url null = halaman belum dibuat, tampil sebagai "Segera". */
                $infoItems = [
                    ['key' => 'rules', 'icon' => 'gavel', 'label' => 'Rules', 'url' => route('server.rules')],
                    ['key' => 'panduan', 'icon' => 'book', 'label' => 'Panduan', 'url' => null],
                    ['key' => 'maps', 'icon' => 'map', 'label' => 'Maps', 'url' => null],
                    ['key' => 'gallery', 'icon' => 'image', 'label' => 'Gallery', 'url' => route('server.gallery')],
                ];
                $isInfoActive = in_array($active, array_column($infoItems, 'key'), true);

                $navStatus = app(\App\Services\ServerStatus::class);
                $navIsOnline = $navStatus->isOnline();
                $navOnlineLabel = $navIsOnline ? number_format($navStatus->onlineCount(), 0, ',', '.').' online' : 'Offline';
            @endphp
            {{-- Menempel di atas saat di-scroll; latar gelap muncul setelah halaman bergeser ([data-scrolled] dari app.js).
                 Tanpa blur dan tanpa perubahan tinggi: keduanya membuat scroll tersendat. --}}
            <header class="sticky top-0 z-30 border-b border-transparent transition-colors duration-200 [view-transition-name:site-header] data-scrolled:border-white/8 data-scrolled:bg-ink-950/95" data-nav>
                <div class="mx-auto flex max-w-6xl items-center gap-4 px-4 py-4">
                    {{-- Kiri & kanan sama-sama flex-1 supaya menu desktop tepat di tengah layar. --}}
                    <div class="lg:flex-1">
                        <a href="{{ route('landing') }}" class="inline-block" title="Pilih server">
                            <img src="{{ $networkIconUrl }}" alt="{{ $siteServer?->name ?? 'Evertale Network' }}" class="h-9 w-auto">
                        </a>
                    </div>

                    {{-- Desktop --}}
                    <nav class="hidden shrink-0 items-center gap-1 text-sm font-semibold text-iron-300 lg:flex" aria-label="Menu utama">
                        @foreach ($navItems as $item)
                            <a href="{{ $item['url'] }}" @class([
                                'shrink-0 rounded-lg px-3.5 py-2 transition hover:bg-white/5 hover:text-white',
                                'bg-white/5 text-gold-300' => $item['key'] === $active,
                            ]) @if ($item['key'] === $active) aria-current="page" @endif>
                                {{ $item['label'] }}
                            </a>
                        @endforeach

                        <div class="group relative">
                            <button type="button" aria-haspopup="true" @class([
                                'flex items-center gap-1 rounded-lg px-3.5 py-2 transition hover:bg-white/5 hover:text-white',
                                'bg-white/5 text-gold-300' => $isInfoActive,
                            ])>
                                Info
                                <x-icon name="chevron-down" class="size-3.5 transition group-focus-within:rotate-180 group-hover:rotate-180" />
                            </button>
                            <div class="invisible absolute top-full left-1/2 z-40 w-48 -translate-x-1/2 pt-2 opacity-0 transition group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                                <div class="rounded-xl border border-white/10 bg-ink-900/95 p-1.5 shadow-[0_20px_40px_rgb(0_0_0/0.5)] backdrop-blur">
                                    @foreach ($infoItems as $item)
                                        @if ($item['url'])
                                            <a href="{{ $item['url'] }}" @class([
                                                'block rounded-lg px-3 py-2 transition hover:bg-white/5 hover:text-white',
                                                'text-gold-300' => $item['key'] === $active,
                                            ]) @if ($item['key'] === $active) aria-current="page" @endif>{{ $item['label'] }}</a>
                                        @else
                                            <span class="flex items-center justify-between rounded-lg px-3 py-2 text-iron-500">
                                                {{ $item['label'] }}
                                                <span class="text-[11px] font-medium">Segera</span>
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </nav>

                    <div class="hidden flex-1 items-center justify-end gap-4 lg:flex">
                    <span @class([
                        'flex shrink-0 items-center gap-2 px-3 py-2 text-sm font-semibold',
                        'text-iron-200' => $navIsOnline,
                        'text-iron-400' => ! $navIsOnline,
                    ])>
                        <span @class(['size-2 rounded-full', 'bg-emerald-400 shadow-[0_0_8px] shadow-emerald-400/70' => $navIsOnline, 'bg-iron-500' => ! $navIsOnline])></span>
                        {{ $navOnlineLabel }}
                    </span>

                    <div class="flex shrink-0 rounded-lg border border-white/10 bg-ink-900/80 p-1 text-xs font-bold">
                        <span class="rounded-md bg-gold-400 px-2.5 py-1 text-ink-950">ID</span>
                        <span class="px-2.5 py-1 text-iron-400">EN</span>
                    </div>
                    </div>

                    {{-- Tombol hamburger (HP/tablet) --}}
                    <button type="button" data-nav-toggle aria-expanded="false" aria-controls="mobile-menu" aria-label="Buka menu"
                        class="group ml-auto grid size-10 place-items-center rounded-lg border border-white/10 bg-ink-900/80 text-iron-100 transition hover:bg-white/10 lg:hidden">
                        <x-icon name="menu" class="size-5 group-aria-expanded:hidden" />
                        <x-icon name="x" class="hidden size-5 group-aria-expanded:block" />
                    </button>
                </div>

                {{-- Panel menu (HP/tablet) --}}
                <div id="mobile-menu" data-nav-menu hidden class="absolute inset-x-0 top-full px-4 lg:hidden!">
                    <nav class="card mx-auto max-w-6xl bg-ink-900/95! p-3 shadow-[0_20px_40px_rgb(0_0_0/0.5)]" aria-label="Menu utama">
                        <div class="grid grid-cols-2 gap-1 text-sm font-semibold text-iron-200 sm:grid-cols-4">
                            @foreach ($navItems as $item)
                                <a href="{{ $item['url'] }}" @class([
                                    'flex items-center gap-2 rounded-lg px-3 py-3 transition hover:bg-white/5 hover:text-white',
                                    'bg-white/5 text-gold-300' => $item['key'] === $active,
                                ]) @if ($item['key'] === $active) aria-current="page" @endif>
                                    <x-icon :name="$item['icon']" class="size-5" />
                                    {{ $item['label'] }}
                                </a>
                            @endforeach
                        </div>

                        <p class="mt-3 border-t border-white/8 px-3 pt-3 text-xs font-semibold text-iron-400">Info</p>
                        <div class="mt-1 grid grid-cols-2 gap-1 text-sm font-semibold text-iron-200 sm:grid-cols-4">
                            @foreach ($infoItems as $item)
                                @if ($item['url'])
                                    <a href="{{ $item['url'] }}" @class([
                                        'flex items-center gap-2 rounded-lg px-3 py-3 transition hover:bg-white/5 hover:text-white',
                                        'bg-white/5 text-gold-300' => $item['key'] === $active,
                                    ]) @if ($item['key'] === $active) aria-current="page" @endif>
                                        <x-icon :name="$item['icon']" class="size-5" />
                                        {{ $item['label'] }}
                                    </a>
                                @else
                                    <span class="flex items-center gap-2 rounded-lg px-3 py-3 text-iron-500">
                                        <x-icon :name="$item['icon']" class="size-5" />
                                        {{ $item['label'] }}
                                        <span class="ml-auto text-[11px] font-medium">Segera</span>
                                    </span>
                                @endif
                            @endforeach
                        </div>

                        <div class="mt-3 flex items-center justify-between border-t border-white/8 px-3 pt-3">
                            <span class="flex items-center gap-2 text-sm font-semibold text-iron-200">
                                <span @class(['size-2 rounded-full', 'bg-emerald-400' => $navIsOnline, 'bg-iron-500' => ! $navIsOnline])></span>
                                {{ $navIsOnline ? $navOnlineLabel : 'Server offline' }}
                            </span>
                            <div class="flex rounded-lg border border-white/10 bg-ink-950/60 p-1 text-xs font-bold">
                                <span class="rounded-md bg-gold-400 px-2.5 py-1 text-ink-950">ID</span>
                                <span class="px-2.5 py-1 text-iron-400">EN</span>
                            </div>
                        </div>
                    </nav>
                </div>
            </header>

            <main>
                {{ $slot }}
            </main>
        </div>

        {{-- Footer --}}
        <footer class="border-t-4 border-ink-950 bg-slate-700 text-iron-200">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-12 md:grid-cols-12">
                <div class="md:col-span-5">
                    @if ($siteServer?->logoUrl())
                        <img src="{{ $siteServer->logoUrl() }}" alt="{{ $siteServer->name }}" class="logo-outline h-16 w-auto">
                    @endif
                    @if ($siteServer?->description)
                        <p class="mt-4 text-sm/relaxed text-iron-300">{{ $siteServer->description }}</p>
                    @endif
                    @if ($siteServer?->address)
                        <div class="mt-4 space-y-1 text-xs text-iron-400">
                            <p>Bedrock / HP: IP <span class="font-mono font-bold text-iron-100">{{ $siteServer->address }}</span>@if ($siteServer->bedrock_port) · Port <span class="font-mono font-bold text-iron-100">{{ $siteServer->bedrock_port }}</span>@endif</p>
                            <p>Java / PC: IP <span class="font-mono font-bold text-iron-100">{{ $siteServer->address }}</span> (tanpa port)</p>
                        </div>
                    @endif
                    <a href="{{ route('landing') }}" class="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-gold-300 hover:text-gold-200">
                        Bagian dari Evertale Network · lihat server lain <x-icon name="arrow-right" class="size-3.5" />
                    </a>
                </div>

                <div class="grid grid-cols-2 gap-8 sm:grid-cols-4 md:col-span-7">
                    <div>
                        <h3 class="font-display text-xl text-gold-300">Toko</h3>
                        <ul class="mt-3 space-y-2 text-sm">
                            <li><a href="{{ route('server.orders.index') }}" class="flex items-center gap-2 hover:text-white"><x-icon name="cart" /> Pesanan Saya</a></li>
                            <li><a href="{{ route('server.store') }}" class="flex items-center gap-2 hover:text-white"><x-icon name="basket" /> Semua Produk</a></li>
                        </ul>
                    </div>
                    @if ($socialLinks !== [])
                        <div>
                            <h3 class="font-display text-xl text-gold-300">Sosial</h3>
                            <ul class="mt-3 space-y-2 text-sm">
                                @foreach ($socialLinks as [$socialLabel, $socialIcon, $socialUrl])
                                    <li><a href="{{ $socialUrl }}" target="_blank" rel="noopener" class="flex items-center gap-2 hover:text-white"><x-icon :name="$socialIcon" /> {{ $socialLabel }}</a></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div>
                        <h3 class="font-display text-xl text-gold-300">Voting</h3>
                        <ul class="mt-3 space-y-2 text-sm">
                            @foreach ($footerVoteSites as $footerVoteSite)
                                <li><a href="{{ $footerVoteSite->vote_url }}" target="_blank" rel="noopener" class="flex items-center gap-2 hover:text-white"><x-icon name="vote" /> {{ $footerVoteSite->name }}</a></li>
                            @endforeach
                            <li><a href="{{ route('server.vote') }}" class="flex items-center gap-2 hover:text-white"><x-icon name="arrow-right" /> Semua situs vote</a></li>
                        </ul>
                    </div>
                    <div>
                        <h3 class="font-display text-xl text-gold-300">Links</h3>
                        <ul class="mt-3 space-y-2 text-sm">
                            @foreach (\App\LegalPage::cases() as $legalPage)
                                <li><a href="{{ route('legal.show', $legalPage) }}" class="hover:text-white">{{ $legalPage->title() }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>

            <div class="border-t border-white/10">
                <div class="mx-auto flex max-w-6xl flex-col gap-1 px-4 py-5 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <p class="font-semibold text-iron-100">© 2021 – {{ date('Y') }} {{ $siteServer?->name ?? 'Evertale' }} · Evertale Network. All rights reserved.</p>
                    <p class="text-xs text-iron-400">Not affiliated with Mojang or Microsoft.</p>
                </div>
            </div>
        </footer>
    </body>
</html>
