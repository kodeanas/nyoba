@props(['title', 'active' => 'dashboard', 'description' => null])

{{--
    Layout panel admin (/dapur-belakang). URL ini sengaja tidak ditautkan dari halaman publik mana pun.
    Semua halaman di sini butuh login admin (middleware auth).
--}}
@php
    /** @var array<int, array{label: string, items: array<int, array{key: string, icon: string, label: string, route: string}>}> $menuGroups */
    $menuGroups = [
        ['label' => 'Utama', 'items' => [
            ['key' => 'dashboard', 'icon' => 'layout-dashboard', 'label' => 'Dashboard', 'route' => 'admin.dashboard'],
            ['key' => 'server-status', 'icon' => 'zap', 'label' => 'Status Server', 'route' => 'admin.server-status'],
        ]],
        ['label' => 'Store', 'items' => [
            ['key' => 'product-categories', 'icon' => 'folder', 'label' => 'Kategori Produk', 'route' => 'admin.product-categories.index'],
            ['key' => 'products', 'icon' => 'package', 'label' => 'Produk', 'route' => 'admin.products.index'],
            ['key' => 'orders', 'icon' => 'cart', 'label' => 'Pesanan', 'route' => 'admin.orders.index'],
        ]],
        ['label' => 'Coin', 'items' => [
            ['key' => 'coin-packages', 'icon' => 'coins', 'label' => 'Paket Coin', 'route' => 'admin.coin-packages.index'],
            ['key' => 'topups', 'icon' => 'chart', 'label' => 'Top Up', 'route' => 'admin.topups.index'],
        ]],
        ['label' => 'Konten', 'items' => [
            ['key' => 'promo-banners', 'icon' => 'image', 'label' => 'Promo Banner', 'route' => 'admin.promo-banners.index'],
            ['key' => 'news', 'icon' => 'newspaper', 'label' => 'Berita', 'route' => 'admin.news.index'],
            ['key' => 'gallery', 'icon' => 'grid', 'label' => 'Gallery', 'route' => 'admin.gallery.index'],
            ['key' => 'comments', 'icon' => 'message', 'label' => 'Komentar', 'route' => 'admin.comments.index'],
            ['key' => 'vote-sites', 'icon' => 'vote', 'label' => 'Vote Website', 'route' => 'admin.vote-sites.index'],
            ['key' => 'rules', 'icon' => 'gavel', 'label' => 'Rules', 'route' => 'admin.rules.index'],
        ]],
        ['label' => 'Pengaturan', 'items' => [
            ['key' => 'settings', 'icon' => 'settings', 'label' => 'Global Setting', 'route' => 'admin.settings'],
        ]],
    ];

    /** Index menu yang sedang aktif — tujuan kembali setelah ganti server. */
    $activeMenuUrl = collect($menuGroups)->flatMap(fn (array $group): array => $group['items'])
        ->firstWhere('key', $active);
    $activeMenuUrl = $activeMenuUrl ? route($activeMenuUrl['route']) : route('admin.dashboard');

    /** Warna titik server di pemilih server (accent_color → kelas Tailwind statis). */
    $serverDotColors = [
        'gold' => 'bg-gold-400',
        'jackal' => 'bg-jackal-500',
        'amethyst' => 'bg-amethyst-500',
        'frost' => 'bg-frost-400',
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">

        <title>{{ $title }} — Dapur Belakang</title>
        <link rel="icon" href="{{ \App\Models\Setting::imageUrl(\App\Models\Setting::NETWORK_ICON) }}" type="image/png">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-ink-950" data-admin-shell>
        {{-- ============ SIDEBAR ============ --}}
        {{-- Desktop (lg+): menempel di kiri. HP/tablet: laci geser dari kiri + overlay. --}}
        <div data-admin-sidebar-overlay hidden class="fixed inset-0 z-40 bg-ink-950/70 backdrop-blur-sm lg:hidden!"></div>

        <aside id="admin-sidebar" data-admin-sidebar
            class="fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col border-r border-white/8 bg-ink-900 transition-transform duration-200 data-[open=true]:translate-x-0 lg:translate-x-0">
            <div class="flex items-center gap-3 border-b border-white/8 px-5 py-4">
                <img src="{{ \App\Models\Setting::imageUrl(\App\Models\Setting::NETWORK_ICON) }}" alt="" class="h-9 w-auto">
                <div class="min-w-0 flex-1">
                    <p class="font-display text-lg leading-tight text-white">Dapur Belakang</p>
                    <p class="text-xs text-iron-400">Evertale Network</p>
                </div>
                <button type="button" data-admin-sidebar-close class="grid size-9 place-items-center rounded-lg text-iron-300 hover:bg-white/5 hover:text-white lg:hidden" aria-label="Tutup menu">
                    <x-icon name="x" class="size-5" />
                </button>
            </div>

            {{-- Pemilih server: kategori, produk, banner, dan vote website mengikuti server ini. Berita berlaku untuk semua server. --}}
            @if ($adminServer)
                <form method="POST" action="{{ route('admin.server.update') }}" class="border-b border-white/8 px-4 py-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="return_to" value="{{ $activeMenuUrl }}">
                    <label for="admin-server" class="text-[11px] font-bold uppercase tracking-[0.2em] text-iron-500">Mengelola server</label>
                    <div class="relative mt-2">
                        <span class="pointer-events-none absolute top-1/2 left-3 size-2.5 -translate-y-1/2 rounded-full {{ $serverDotColors[$adminServer->accent_color] ?? 'bg-iron-400' }}"></span>
                        <select id="admin-server" name="server_id" data-auto-submit
                            class="w-full cursor-pointer appearance-none rounded-lg border border-white/10 bg-ink-950 py-2.5 pr-9 pl-8 text-sm font-bold text-white focus:border-gold-400 focus:outline-none">
                            @foreach ($adminServers as $server)
                                <option value="{{ $server->id }}" @selected($server->is($adminServer))>
                                    {{ $server->name }}{{ $server->is_coming_soon ? ' (Coming Soon)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <x-icon name="chevrons-up-down" class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-iron-400" />
                    </div>
                    <noscript><button type="submit" class="mt-2 w-full rounded-lg bg-white/10 py-1.5 text-xs font-semibold text-white">Ganti server</button></noscript>
                </form>
            @endif

            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5" aria-label="Menu admin">
                @foreach ($menuGroups as $group)
                    <div>
                        <p class="px-3 text-[11px] font-bold uppercase tracking-[0.2em] text-iron-500">{{ $group['label'] }}</p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($group['items'] as $item)
                                @php($isActive = $item['key'] === $active)
                                <li>
                                    <a href="{{ route($item['route']) }}" @class([
                                        'relative flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold transition',
                                        'bg-gold-400/10 text-gold-300 before:absolute before:inset-y-2 before:-left-3 before:w-1 before:rounded-r before:bg-gold-400' => $isActive,
                                        'text-iron-300 hover:bg-white/5 hover:text-white' => ! $isActive,
                                    ]) @if ($isActive) aria-current="page" @endif>
                                        <x-icon :name="$item['icon']" class="size-5" />
                                        {{ $item['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>

            <div class="border-t border-white/8 p-3">
                <a href="{{ route('landing') }}" target="_blank" rel="noopener"
                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold text-iron-300 transition hover:bg-white/5 hover:text-white">
                    <x-icon name="external" class="size-5" /> Lihat website
                </a>
            </div>
        </aside>

        {{-- ============ AREA KONTEN ============ --}}
        <div class="lg:pl-72">
            {{-- Topbar --}}
            <header class="sticky top-0 z-30 border-b border-white/8 bg-ink-950/85 backdrop-blur-md">
                <div class="flex items-center gap-3 px-4 py-3 sm:px-6">
                    <button type="button" data-admin-sidebar-open aria-controls="admin-sidebar" aria-expanded="false" aria-label="Buka menu"
                        class="grid size-10 place-items-center rounded-lg border border-white/10 bg-ink-900 text-iron-100 hover:bg-white/10 lg:hidden">
                        <x-icon name="menu" class="size-5" />
                    </button>

                    <nav class="min-w-0 flex-1 text-sm" aria-label="Breadcrumb">
                        <ol class="flex items-center gap-1.5 text-iron-400">
                            <li class="hidden sm:block"><a href="{{ route('admin.dashboard') }}" class="hover:text-white">Dapur Belakang</a></li>
                            <li class="hidden sm:block" aria-hidden="true">/</li>
                            <li class="truncate font-semibold text-white" aria-current="page">{{ $title }}</li>
                        </ol>
                    </nav>

                    {{-- Admin yang sedang login --}}
                    <div class="flex items-center gap-3">
                        <div class="hidden text-right sm:block">
                            <p class="text-sm font-semibold text-white">{{ auth()->user()?->name }}</p>
                            <p class="text-xs text-iron-400">{{ auth()->user()?->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.logout') }}">
                            @csrf
                            <button type="submit" class="grid size-9 place-items-center rounded-lg bg-white/5 text-iron-300 hover:bg-white/10 hover:text-white" aria-label="Keluar" title="Keluar">
                                <x-icon name="logout" />
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            <main class="px-4 py-6 sm:px-6 lg:py-8">
                {{-- Judul halaman + slot aksi (mis. tombol "Tambah") --}}
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 class="font-display text-3xl text-white">{{ $title }}</h1>
                        @if ($description)
                            <p class="mt-1 max-w-2xl text-sm text-iron-400">{{ $description }}</p>
                        @endif
                    </div>
                    @isset($actions)
                        <div class="flex flex-wrap gap-2">{{ $actions }}</div>
                    @endisset
                </div>

                {{-- Pesan hasil aksi (flash) --}}
                @if (session('status'))
                    <div class="mt-6 flex items-start gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300" role="status">
                        <x-icon name="check" class="mt-0.5 size-5 shrink-0" /> {{ session('status') }}
                    </div>
                @endif
                @if (session('error'))
                    <div class="mt-6 flex items-start gap-3 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300" role="alert">
                        <x-icon name="alert" class="mt-0.5 size-5 shrink-0" /> {{ session('error') }}
                    </div>
                @endif

                <div class="mt-6">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </body>
</html>
