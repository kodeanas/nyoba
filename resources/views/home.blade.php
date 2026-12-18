{{--
    Beranda EvertaleMC (HomeController). Banner, berita, Rank Populer & Produk Unggulan dari database; sisanya masih contoh.
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Product> $featuredProducts  produk yang dicentang "Produk unggulan" di admin
    @var \App\Models\ProductCategory|null $rankCategory
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Product> $featuredRanks
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\NewsPost> $latestNews
    @var \App\Models\Server $server  profil server (logo, tagline, alamat) dari Global Setting
    @var \App\Services\ServerStatus $serverStatus  data asli dari plugin EvertaleWebStatistic (online, Top Balance)
    @var list<array{position: int, name: string, balance: ?float, rankImageUrl: ?string, avatarUrl: string}> $topBalances
    @var \Illuminate\Support\Carbon|null $topBalancesUpdatedAt
--}}
@php
    /**
     * Data contoh statis — nanti diganti data dari backend.
     * Semua barang di store dibayar langsung pakai QRIS (Rupiah).
     */

    /** Kotak "Produk Unggulan" di sidebar berita (contoh, sedang disembunyikan). */
    $sidebarFeaturedProducts = [
        ['name' => '$150.000 Balance', 'oldPrice' => 65000, 'price' => 50000, 'color' => 'bg-gold-400'],
        ['name' => 'Rank Crescent', 'oldPrice' => 100000, 'price' => 75000, 'color' => 'bg-emerald-500'],
        ['name' => 'Crate Key Mythic', 'oldPrice' => 20000, 'price' => 15000, 'color' => 'bg-amethyst-500'],
    ];

    /** Username Minecraft (avatar diambil dari skin via mc-heads.net). */
    $topCustomer = 'NalaBlu';
    $latestBuyers = ['Steve', 'Alex', 'NalaBlu', 'RizkyPvP', 'BudiCraft', 'Kael_ID', 'DewiBuilds', 'FajarMC', 'AyuChan', 'RafiGG'];

    /** Uang in-game EssentialsX ($), tanpa desimal. */
    $formatMoney = fn (?float $amount): string => $amount === null ? '—' : '$'.number_format($amount, 0, ',', '.');
@endphp

<x-layouts.app title="Beranda — EvertaleMC">

    {{-- ============ HERO ============ --}}
    {{-- Tinggi = 1 layar dikurangi navbar (4.5rem). Video ikut menutupi area di belakang navbar. --}}
    <section class="relative flex min-h-[calc(100dvh-4.5rem)] flex-col">
        <div class="absolute inset-x-0 -top-18 bottom-0 -z-10 overflow-hidden">
            {{-- Blur tipis supaya video tidak "bertabrakan" dengan logo --}}
            <video class="size-full scale-105 object-cover blur-[3px] motion-reduce:hidden" autoplay muted loop playsinline preload="auto" aria-hidden="true">
                <source src="{{ asset('videos/hero.webm') }}" type="video/webm">
            </video>
            {{-- Overlay: gelap merata + sorotan gelap di tengah di belakang konten --}}
            <div class="absolute inset-0 bg-ink-950/55"></div>
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_55%_50%_at_50%_50%,rgb(11_11_16/0.8),transparent)]"></div>
            <div class="absolute inset-x-0 top-0 h-40 bg-linear-to-b from-ink-950/80 to-transparent"></div>
            <div class="absolute inset-x-0 bottom-0 h-48 bg-linear-to-t from-ink-950 to-transparent"></div>
        </div>

        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col items-center justify-center px-4 py-6 short:py-4 text-center [text-shadow:0_2px_10px_rgb(0_0_0/0.85)] sm:py-8">
            {{-- Logo server --}}
            @if ($server->logoUrl())
                <img src="{{ $server->logoUrl() }}" alt="{{ $server->name }}"
                    class="logo-outline-strong logo-float w-[min(46rem,86vw)] max-h-[26vh] object-contain sm:max-h-[34vh] short:max-h-[27vh]">
            @endif

            <h1 class="mt-4 font-pixel text-[1.75rem]/tight font-semibold text-balance text-white sm:mt-5 sm:text-5xl lg:text-[3.5rem] short:mt-3 short:lg:text-5xl" data-typewriter>{{ $server->tagline ?: $server->name }}</h1>
            @if ($server->subtitle)
                <p class="mx-auto mt-2 max-w-2xl text-sm text-balance text-iron-200 sm:mt-3 sm:text-lg">{{ $server->subtitle }}</p>
            @endif

            {{-- Alamat server --}}
            <div class="mt-5 flex w-full max-w-4xl flex-col gap-2.5 rounded-2xl border border-white/10 bg-ink-950/80 p-2.5 backdrop-blur-md sm:mt-7 sm:max-w-xl sm:gap-3 sm:p-3 lg:max-w-4xl lg:flex-row lg:items-center lg:justify-between lg:p-4 short:mt-5 [text-shadow:none]">
                <div class="flex items-center gap-3">
                    <span class="hidden pl-2 text-xs font-bold whitespace-nowrap uppercase tracking-[0.2em] text-iron-400 lg:block">Alamat Server</span>
                    <button type="button" data-copy="{{ $server->address }}" title="Salin alamat server"
                        class="flex flex-1 items-center justify-between gap-4 rounded-xl border-2 border-gold-500/60 bg-ink-900 px-4 py-2.5 font-mono text-lg font-bold text-gold-300 sm:px-5 sm:py-3 sm:text-2xl lg:flex-none">
                        <span data-copy-label>{{ $server->address }}</span>
                        <x-icon name="copy" class="size-5 text-iron-400" />
                    </button>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 px-1 pb-0.5 text-xs text-iron-200 sm:gap-x-6 sm:px-2 sm:text-sm lg:pb-0 lg:text-base">
                    @if ($server->bedrock_port)
                        <span class="flex items-center gap-1.5 sm:gap-2">
                            <x-icon name="phone" class="size-4 text-emerald-400 sm:size-5" /> Bedrock · port
                            <button type="button" data-copy="{{ $server->bedrock_port }}" title="Salin port"
                                class="flex items-center gap-1 rounded-md border border-white/10 bg-ink-900 px-1.5 py-0.5 font-mono text-xs font-bold text-white sm:px-2 sm:text-sm"><span data-copy-label>{{ $server->bedrock_port }}</span> <x-icon name="copy" class="size-3.5" /></button>
                        </span>
                    @endif
                    <span class="flex items-center gap-1.5 sm:gap-2"><x-icon name="monitor" class="size-4 text-slate-300 sm:size-5" /> Java · cukup IP</span>
                </div>
            </div>
            <p class="mt-2 text-xs text-iron-300">Ketuk untuk menyalin{{ $server->versions ? ' · Versi '.$server->versions : '' }}</p>

            {{-- Status: pemain online & Discord (HP: 2 kolom sama lebar) --}}
            <div class="mt-5 grid w-full grid-cols-2 gap-2.5 sm:mt-7 sm:max-w-xl sm:gap-4 lg:flex lg:w-auto lg:max-w-none lg:flex-wrap lg:items-center lg:justify-center short:mt-4 [text-shadow:none]">
                @php
                    $isServerOnline = $serverStatus->isOnline();
                @endphp
                <div @class([
                    'flex min-w-0 items-center gap-2 rounded-full border-2 bg-ink-950/80 py-1.5 pr-2.5 pl-1 backdrop-blur-md sm:gap-3 sm:py-2.5 sm:pr-8 sm:pl-2.5 short:sm:py-2 short:sm:pr-6',
                    'border-emerald-500/30' => $isServerOnline,
                    'border-white/10' => ! $isServerOnline,
                ])>
                    <span @class([
                        'grid size-9 shrink-0 place-items-center rounded-full sm:size-14 short:sm:size-11',
                        'bg-emerald-500 text-ink-950 shadow-[0_0_24px_rgb(69_179_86/0.5)]' => $isServerOnline,
                        'bg-ink-700 text-iron-400' => ! $isServerOnline,
                    ])>
                        <x-icon name="play" class="size-5 fill-current sm:size-7 short:sm:size-5" />
                    </span>
                    <span class="min-w-0 text-left">
                        @if ($isServerOnline)
                            <span class="block truncate text-[13px] font-bold uppercase text-emerald-400 sm:text-lg sm:tracking-wide short:sm:text-base">{{ number_format($serverStatus->onlineCount(), 0, ',', '.') }} <span class="hidden lg:inline">Pemain</span> Online</span>
                        @else
                            <span class="block truncate text-[13px] font-bold uppercase text-iron-300 sm:text-lg sm:tracking-wide short:sm:text-base">Server Offline</span>
                        @endif
                        <span class="block truncate text-[11px] text-iron-300 sm:text-sm">{{ $server->modes }}</span>
                    </span>
                </div>
                @if ($discordUrl = \App\Models\Setting::get(\App\Models\Setting::SOCIAL_DISCORD_URL))
                @php
                    /** Jumlah member asli dari API invite Discord (cache 15 menit); null = belum tersedia. */
                    $discordCounts = app(\App\Services\DiscordInvite::class)->counts();
                    $discordLabel = \App\Models\Setting::get(\App\Models\Setting::SOCIAL_DISCORD_LABEL) ?: 'Discord';
                @endphp
                <a href="{{ $discordUrl }}" target="_blank" rel="noopener" class="flex min-w-0 items-center gap-2 rounded-full border-2 border-slate-400/30 bg-ink-950/80 py-1.5 pr-2.5 pl-1 backdrop-blur-md hover:border-slate-400/60 sm:gap-3 sm:py-2.5 sm:pr-8 sm:pl-2.5 short:sm:py-2 short:sm:pr-6">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-500 text-white shadow-[0_0_24px_rgb(108_108_146/0.5)] sm:size-14 short:sm:size-11">
                        <x-icon name="discord" class="size-6 sm:size-8 short:sm:size-6" />
                    </span>
                    <span class="min-w-0 text-left">
                        @if ($discordCounts)
                            <span class="block truncate text-[13px] font-bold uppercase text-slate-300 sm:text-lg sm:tracking-wide short:sm:text-base">{{ number_format($discordCounts['members'], 0, ',', '.') }} <span class="lg:hidden">Discord</span><span class="hidden lg:inline">Member Discord</span></span>
                            <span class="block truncate font-mono text-[11px] uppercase text-iron-300 sm:text-sm">{{ number_format($discordCounts['online'], 0, ',', '.') }} online · {{ $discordLabel }}</span>
                        @else
                            <span class="block truncate text-[13px] font-bold uppercase text-slate-300 sm:text-lg sm:tracking-wide short:sm:text-base">Gabung Discord</span>
                            <span class="block truncate font-mono text-[11px] uppercase text-iron-300 sm:text-sm">{{ $discordLabel }}</span>
                        @endif
                    </span>
                </a>
                @endif
            </div>
        </div>

        <a href="#banner" class="mx-auto mb-4 short:mb-3 flex sm:mb-6 flex-col items-center gap-1 text-xs font-semibold uppercase tracking-widest text-iron-300 hover:text-white">
            Scroll
            <x-icon name="chevron-down" class="size-5 animate-bounce" />
        </a>
    </section>

    {{-- ============ BANNER PROMO (CAROUSEL) ============ --}}
    {{-- Diatur di admin (Promo Banner). Geser manual (swipe/scroll-snap) tetap jalan tanpa JS; JS di app.js menambah autoplay, panah, dan dot. --}}
    @if ($promoBanners->isNotEmpty())
    <section id="banner" class="mx-auto mt-10 max-w-6xl scroll-mt-6 px-4" data-reveal data-carousel aria-roledescription="carousel" aria-label="Banner promo">
        <div class="group/carousel relative">
            <div data-carousel-track class="relative flex snap-x snap-mandatory overflow-x-auto scroll-smooth rounded-2xl border border-white/10 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                @foreach ($promoBanners as $banner)
                    <x-promo-banner :banner="$banner" :slide-label="$loop->iteration.' dari '.$loop->count" />
                @endforeach
            </div>

            @if ($promoBanners->count() > 1)
                {{-- Panah --}}
                <button type="button" data-carousel-prev aria-label="Banner sebelumnya"
                    class="absolute top-1/2 left-3 hidden size-11 -translate-y-1/2 place-items-center rounded-full border border-white/15 bg-ink-950/70 text-white opacity-0 backdrop-blur transition group-hover/carousel:opacity-100 hover:bg-ink-950 md:grid">
                    <x-icon name="arrow-right" class="size-5 rotate-180" />
                </button>
                <button type="button" data-carousel-next aria-label="Banner berikutnya"
                    class="absolute top-1/2 right-3 hidden size-11 -translate-y-1/2 place-items-center rounded-full border border-white/15 bg-ink-950/70 text-white opacity-0 backdrop-blur transition group-hover/carousel:opacity-100 hover:bg-ink-950 md:grid">
                    <x-icon name="arrow-right" class="size-5" />
                </button>
            @endif
        </div>

        @if ($promoBanners->count() > 1)
            {{-- Dot --}}
            <div class="mt-4 flex justify-center gap-2">
                @foreach ($promoBanners as $banner)
                    <button type="button" data-carousel-dot aria-label="Ke banner {{ $loop->iteration }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"
                        class="h-2.5 w-2.5 rounded-full bg-white/25 transition-all hover:bg-white/50 aria-[current=true]:w-8 aria-[current=true]:bg-gold-400"></button>
                @endforeach
            </div>
        @endif
    </section>
    @endif

    {{-- ============ RANK POPULER ============ --}}
    @if ($rankCategory && $featuredRanks->isNotEmpty())
    <section id="rank" class="mx-auto mt-16 max-w-6xl scroll-mt-6 px-4" data-reveal data-carousel data-carousel-autoplay="false" aria-label="Rank populer">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-amethyst-400">Store » Rank</p>
                <h2 class="font-display text-3xl text-white">Rank Populer</h2>
            </div>
            <a href="{{ route('evertalemc.store.category', $rankCategory->slug) }}" class="flex items-center gap-1 text-sm font-semibold text-gold-300 hover:text-gold-200">
                <x-icon name="crown" /> Lihat semua rank <x-icon name="arrow-right" />
            </a>
        </div>

        <div data-carousel-track class="mt-3 relative -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pt-3 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:overflow-visible sm:p-0 [&::-webkit-scrollbar]:hidden sm:mt-6 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($featuredRanks as $rank)
                <x-rank-card :product="$rank" class="w-[78%] shrink-0 snap-start sm:w-auto" />
            @endforeach
        </div>

        {{-- Dot (mobile saja) --}}
        <div class="mt-3 flex justify-center gap-2 sm:hidden">
            @foreach ($featuredRanks as $rank)
                <button type="button" data-carousel-dot aria-label="Ke rank {{ $rank->name }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"
                    class="h-2 w-2 rounded-full bg-white/25 transition-all aria-[current=true]:w-6 aria-[current=true]:bg-gold-400"></button>
            @endforeach
        </div>
    </section>
    @endif

    {{-- ============ PRODUK UNGGULAN ============ --}}
    {{-- Produk yang dicentang "Produk unggulan" di admin. Tiap produk memakai kartu tipenya sendiri, sama seperti di store. --}}
    @if ($featuredProducts->isNotEmpty())
    <section id="unggulan" class="mx-auto mt-16 max-w-6xl scroll-mt-6 px-4" data-reveal data-carousel data-carousel-autoplay="false" aria-label="Produk unggulan">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-gold-400">Store</p>
                <h2 class="font-display text-3xl text-white">Produk Unggulan</h2>
            </div>
            <a href="{{ route('evertalemc.store') }}" class="flex items-center gap-1 text-sm font-semibold text-gold-300 hover:text-gold-200">
                <x-icon name="basket" /> Lihat semua produk <x-icon name="arrow-right" />
            </a>
        </div>

        <div data-carousel-track class="mt-3 relative -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pt-3 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:overflow-visible sm:p-0 [&::-webkit-scrollbar]:hidden sm:mt-6 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($featuredProducts as $product)
                @if ($product->category->display_type === \App\ProductDisplayType::Rank)
                    <x-rank-card :product="$product" class="w-[78%] shrink-0 snap-start sm:w-auto" />
                @elseif ($product->category->display_type === \App\ProductDisplayType::Bundle)
                    <x-bundle-card :product="$product" class="w-[78%] shrink-0 snap-start sm:w-auto" />
                @else
                    <x-product-card :product="$product" class="w-[78%] shrink-0 snap-start sm:w-auto" />
                @endif
            @endforeach
        </div>

        {{-- Dot (mobile saja) --}}
        <div class="mt-3 flex justify-center gap-2 sm:hidden">
            @foreach ($featuredProducts as $product)
                <button type="button" data-carousel-dot aria-label="Ke {{ $product->name }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"
                    class="h-2 w-2 rounded-full bg-white/25 transition-all aria-[current=true]:w-6 aria-[current=true]:bg-gold-400"></button>
            @endforeach
        </div>
    </section>
    @endif

    {{-- ============ BERITA + SIDEBAR ============ --}}
    <section class="mx-auto mt-16 grid max-w-6xl gap-6 px-4 lg:grid-cols-[1fr_20rem]" data-reveal="stagger">
        <div class="space-y-4">
            <h2 class="font-display text-3xl text-white">Berita Terbaru</h2>

            @forelse ($latestNews as $post)
                <x-news-card :post="$post" />
            @empty
                <div class="card px-6 py-10 text-center text-sm text-iron-400">Belum ada berita. Pantau terus ya!</div>
            @endforelse

            @if ($latestNews->isNotEmpty())
                <div class="text-center">
                    <a href="{{ route('evertalemc.news.index') }}" class="btn-block bg-slate-600 text-sm text-white">Lihat berita lainnya</a>
                </div>
            @endif
        </div>

        <aside class="grid content-start gap-4 sm:grid-cols-2 lg:grid-cols-1">
            {{-- Featured products (contoh). Disembunyikan dulu; ubah $showFeaturedSidebar jadi true untuk memunculkan lagi. --}}
            @php $showFeaturedSidebar = false; @endphp
            @if ($showFeaturedSidebar)
            <div class="card p-5 sm:col-span-2 lg:col-span-1">
                <h3 class="font-display text-xl text-gold-300">Produk Unggulan</h3>
                <ul class="mt-4 space-y-4">
                    @foreach ($sidebarFeaturedProducts as $product)
                        <li class="flex items-center gap-3">
                            <span class="size-10 shrink-0 rounded-md border-2 border-ink-950 {{ $product['color'] }} shadow-[inset_-4px_-4px_0_rgb(0_0_0/0.25),inset_4px_4px_0_rgb(255_255_255/0.25)]"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-sm font-semibold text-white">{{ $product['name'] }}</p>
                                    <span class="shrink-0 rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-bold text-white">25% OFF</span>
                                </div>
                                <x-price :amount="$product['price']" :old="$product['oldPrice']" size="sm" />
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
            @endif

            <x-top-customer-card :name="$topCustomer" />
            <x-latest-buyers-card :buyers="$latestBuyers" />
        </aside>
    </section>

    {{-- ============ LEADERBOARD + VOTE PARTY ============ --}}
    <section id="komunitas" class="mx-auto mt-16 grid max-w-6xl scroll-mt-6 gap-6 px-4 pb-16 lg:grid-cols-[1.15fr_1fr]" data-reveal="stagger">

        {{-- Leaderboard: Top Balance --}}
        <div class="card overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-white/8 px-5 py-4">
                <h2 class="flex items-center gap-2 font-display text-2xl text-white"><x-icon name="trophy" class="size-6 text-gold-400" /> Top Balance</h2>
                @if ($topBalancesUpdatedAt)
                    <time class="text-xs text-iron-400" datetime="{{ $topBalancesUpdatedAt->toIso8601String() }}">Diperbarui {{ $topBalancesUpdatedAt->diffForHumans() }}</time>
                @endif
            </div>

            @if ($topBalances === [])
                <p class="px-5 py-12 text-center text-sm text-iron-400">Data Top Balance belum tersedia. Muncul otomatis setelah server mengirim data.</p>
            @else

            {{-- Podium 3 besar (urutan tampil: 2 · 1 · 3) --}}
            @php
                $podiumStyles = [
                    1 => ['order' => 'order-2', 'height' => 'h-24', 'bar' => 'bg-linear-to-b from-gold-400 to-gold-600 text-ink-950', 'ring' => 'border-gold-400', 'head' => 'size-16'],
                    2 => ['order' => 'order-1', 'height' => 'h-16', 'bar' => 'bg-linear-to-b from-iron-200 to-iron-400 text-ink-950', 'ring' => 'border-iron-300', 'head' => 'size-14'],
                    3 => ['order' => 'order-3', 'height' => 'h-12', 'bar' => 'bg-linear-to-b from-gold-600 to-gold-800 text-white', 'ring' => 'border-gold-600', 'head' => 'size-14'],
                ];
            @endphp
            <div class="grid grid-cols-3 items-end gap-3 bg-linear-to-b from-gold-900/40 to-transparent px-5 pt-6">
                @foreach (array_slice($topBalances, 0, 3) as $index => $player)
                    @php($style = $podiumStyles[$index + 1])
                    <div class="{{ $style['order'] }} flex flex-col items-center text-center">
                        @if ($index === 0)
                            <x-icon name="crown" class="mb-1 size-6 fill-gold-400 text-gold-600" />
                        @endif
                        <img src="{{ $player['avatarUrl'] }}" alt="Skin {{ $player['name'] }}" width="64" height="64"
                            class="{{ $style['head'] }} rounded-md border-2 {{ $style['ring'] }} bg-ink-700 [image-rendering:pixelated]" loading="lazy">
                        <p class="mt-2 w-full truncate text-sm font-semibold text-white">{{ $player['name'] }}</p>
                        <p class="font-display text-lg text-gold-300">{{ $formatMoney($player['balance']) }}</p>
                        <div class="mt-2 grid w-full place-items-center rounded-t-lg font-display text-2xl {{ $style['height'] }} {{ $style['bar'] }}">{{ $index + 1 }}</div>
                    </div>
                @endforeach
            </div>

            {{-- Peringkat 4–10 --}}
            <ol class="divide-y divide-white/5">
                @foreach (array_slice($topBalances, 3) as $index => $player)
                    <li class="flex items-center gap-3 px-5 py-2.5 transition hover:bg-white/3">
                        <span class="w-6 text-center font-mono text-sm font-bold text-iron-400">{{ $index + 4 }}</span>
                        <img src="{{ $player['avatarUrl'] }}" alt="" width="32" height="32"
                            class="size-8 rounded bg-ink-700 [image-rendering:pixelated]" loading="lazy">
                        <span class="min-w-0 flex-1 truncate text-sm font-semibold text-iron-100">{{ $player['name'] }}</span>
                        <span class="font-mono text-sm font-bold text-gold-300">{{ $formatMoney($player['balance']) }}</span>
                    </li>
                @endforeach
            </ol>
            @endif
        </div>

        {{-- Vote Party --}}
        <div @class([
            'card flex flex-col overflow-hidden',
            'border-emerald-500/50! shadow-[0_0_40px_rgb(69_179_86/0.2)]' => $voteParty['isReached'],
        ])>
            <div class="flex items-center justify-between gap-3 border-b border-white/8 px-5 py-4">
                <h2 class="flex items-center gap-2 font-display text-2xl text-white"><x-icon name="vote" class="size-6 text-emerald-400" /> Vote Party</h2>
                @if ($voteParty['isReached'])
                    <span class="flex items-center gap-1.5 rounded-full bg-emerald-500 px-2.5 py-1 text-xs font-black uppercase text-ink-950">
                        <x-icon name="check" class="size-3.5" /> Tercapai
                    </span>
                @elseif ($voteParty['isAvailable'])
                    <span class="flex items-center gap-1.5 rounded-full bg-gold-500/15 px-2.5 py-1 text-xs font-bold uppercase text-gold-300">
                        <span class="size-2 animate-pulse rounded-full bg-gold-400"></span> Berjalan
                    </span>
                @endif
            </div>

            <div class="flex flex-1 flex-col p-5">
                <x-vote-party-progress :vote-party="$voteParty" />

                <x-vote-rewards :rewards="$voteParty['voterRewards']" class="mt-5" />

                {{-- Voter terakhir --}}
                <div class="mt-5 flex items-center gap-3">
                    <div class="flex -space-x-2">
                        @foreach ($voteParty['recentVoters'] as $voter)
                            <img src="https://mc-heads.net/avatar/{{ $voter }}/32" alt="{{ $voter }}" title="{{ $voter }}" width="32" height="32"
                                class="size-8 rounded border-2 border-ink-900 bg-ink-700 [image-rendering:pixelated]" loading="lazy">
                        @endforeach
                    </div>
                    <p class="text-xs text-iron-400">baru saja vote</p>
                </div>

                {{-- Tombol vote --}}
                <div class="mt-auto grid gap-2 pt-6 sm:grid-cols-2">
                    @foreach ($voteSites as $voteSite)
                        <a href="{{ $voteSite->vote_url }}" target="_blank" rel="noopener" class="btn-block bg-emerald-500 text-sm text-ink-950">
                            <x-icon name="vote" /> Vote di {{ $voteSite->name }}
                        </a>
                    @endforeach
                    <a href="{{ route('evertalemc.vote') }}" @class([
                        'btn-block bg-white/5 text-sm text-white hover:bg-white/10',
                        'sm:col-span-2' => $voteSites->count() % 2 === 0,
                    ])>
                        Semua situs vote <x-icon name="arrow-right" />
                    </a>
                </div>
            </div>
        </div>
    </section>

</x-layouts.app>
