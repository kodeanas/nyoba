@php
    use App\Models\Server;
    use App\Models\Setting;

    /**
     * Halaman pilih server. Logo, teks, dan data server diatur di Global Setting; server yang disembunyikan tidak tampil.
     * Urutan: kiri-atas, kanan-atas, kiri-bawah, kanan-bawah (urutan server).
     */
    $servers = Server::query()->where('is_hidden', false)->ordered()->get();

    /** Warna kartu per accent_color server (kelas Tailwind statis). */
    $accentStyles = [
        'gold' => ['card' => 'from-gold-900/90 hover:border-gold-400 hover:shadow-[0_0_50px_rgb(242_193_78/0.25)]', 'bar' => 'bg-gold-400', 'glow' => 'bg-gold-400/20', 'address' => 'text-gold-300', 'button' => 'bg-gold-400 text-ink-950'],
        'jackal' => ['card' => 'from-jackal-900/90 hover:border-jackal-400 hover:shadow-[0_0_50px_rgb(230_84_84/0.25)]', 'bar' => 'bg-jackal-500', 'glow' => 'bg-jackal-500/20', 'address' => 'text-jackal-300', 'button' => 'bg-jackal-500 text-white'],
        'amethyst' => ['card' => 'from-amethyst-600/40 hover:border-amethyst-400 hover:shadow-[0_0_50px_rgb(169_79_208/0.25)]', 'bar' => 'bg-amethyst-500', 'glow' => 'bg-amethyst-500/20', 'address' => 'text-amethyst-400', 'button' => 'bg-amethyst-500 text-white'],
        'frost' => ['card' => 'from-frost-900/90 hover:border-frost-400 hover:shadow-[0_0_50px_rgb(76_188_245/0.25)]', 'bar' => 'bg-frost-400', 'glow' => 'bg-frost-400/20', 'address' => 'text-frost-300', 'button' => 'bg-frost-400 text-ink-950'],
    ];

    /** Jumlah pemain online asli per server (dikirim plugin EvertaleWebStatistic di server itu). */
    $serverStatuses = $servers->filter->isPublic()->mapWithKeys(fn (Server $server): array => [$server->id => \App\Services\ServerStatus::forServer($server)]);

    $discordUrl = Setting::get(Setting::SOCIAL_DISCORD_URL);
    $discordCounts = $discordUrl ? app(\App\Services\DiscordInvite::class)->counts() : null;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Evertale Network — Pilih Server</title>
        <link rel="icon" href="{{ Setting::imageUrl(Setting::NETWORK_ICON) }}">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <x-maintenance-notice />
        <div class="page-backdrop relative isolate flex min-h-dvh flex-col overflow-hidden lg:h-dvh">
            <div class="pixel-grid pointer-events-none absolute inset-0 -z-10"></div>

            {{-- Video background --}}
            <div class="absolute inset-0 -z-10 overflow-hidden">
                <x-background-video />
                <div class="absolute inset-0 bg-ink-950/60"></div>
                <div class="absolute inset-0 bg-radial from-transparent to-ink-950/80"></div>
            </div>

            {{-- Bar atas --}}
            <header class="mx-auto flex w-full max-w-6xl items-center justify-between px-4 py-4 short:py-3">
                <img src="{{ Setting::imageUrl(Setting::NETWORK_ICON) }}" alt="Evertale" class="h-8 w-auto">
                <div class="flex rounded-lg border border-white/10 bg-ink-900/80 p-1 text-xs font-bold">
                    <span class="rounded-md bg-gold-400 px-2.5 py-1 text-ink-950">ID</span>
                    <span class="px-2.5 py-1 text-iron-400">EN</span>
                </div>
            </header>

            {{-- Isi --}}
            <main class="mx-auto flex w-full max-w-6xl flex-1 flex-col items-center justify-center gap-6 px-4 pb-2 text-center short:gap-4">
                <div>
                    <img fetchpriority="high" src="{{ Setting::imageUrl(Setting::NETWORK_LOGO) }}" alt="Evertale Network"
                        class="mx-auto h-24 w-auto drop-shadow-[0_12px_30px_rgb(0_0_0/0.6)] sm:h-28 lg:h-[clamp(5rem,12vh,9rem)]">
                    <h1 class="mt-2 font-display text-2xl text-white sm:text-3xl lg:text-4xl short:lg:text-3xl">{{ Setting::get(Setting::LANDING_TITLE) }}</h1>
                    @if (Setting::get(Setting::LANDING_SUBTITLE))
                        <p class="mt-1 text-sm text-iron-300 sm:text-base short:lg:hidden">{{ Setting::get(Setting::LANDING_SUBTITLE) }}</p>
                    @endif
                </div>

                <div class="grid w-full gap-5 md:grid-cols-2 short:gap-4">
                    @foreach ($servers as $server)
                        @php
                            $homeUrl = $server->homeUrl();
                            $isComingSoon = $homeUrl === null;
                            $style = $accentStyles[$server->accent_color] ?? $accentStyles['gold'];
                            $tag = $isComingSoon ? 'div' : 'a';
                        @endphp
                        <{{ $tag }} @if (! $isComingSoon) href="{{ $homeUrl }}" @else aria-disabled="true" @endif
                            @class([
                                'group relative flex flex-col overflow-hidden rounded-2xl border-2 border-white/10 bg-linear-to-b to-ink-900/90 backdrop-blur-sm transition duration-300',
                                $style['card'],
                                'md:odd:last:col-span-2 md:odd:last:w-[calc(50%-0.625rem)] md:odd:last:justify-self-center',
                                'hover:-translate-y-1.5' => ! $isComingSoon,
                                'cursor-not-allowed select-none' => $isComingSoon,
                            ])>
                            <div class="h-1.5 {{ $style['bar'] }}"></div>
                            <div class="pointer-events-none absolute top-6 left-1/2 -z-10 h-32 w-3/4 -translate-x-1/2 rounded-full blur-3xl {{ $style['glow'] }}"></div>


                            <div @class(['flex flex-1 flex-col items-center p-5 short:p-4', 'opacity-60 grayscale-[35%]' => $isComingSoon])>
                                <img fetchpriority="high" src="{{ $server->logoUrl() }}" alt="{{ $server->name }}" @class([
                                    'logo-outline h-24 w-auto max-w-full object-contain transition duration-300 lg:h-[clamp(4.5rem,12vh,8.5rem)] short:lg:h-[10vh]',
                                    'group-hover:scale-105' => ! $isComingSoon,
                                ])>

                                <div class="mt-3 flex flex-wrap items-center justify-center gap-2 text-xs lg:text-sm">
                                    @if ($server->is_maintenance && ! $isComingSoon)
                                        <span class="flex items-center gap-1.5 rounded-full bg-gold-400/20 px-2.5 py-1 font-black uppercase tracking-wide text-gold-200">
                                            <x-icon name="construction" class="size-3.5" /> Maintenance
                                        </span>
                                    @elseif ($isComingSoon)
                                        <span class="flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 font-black uppercase tracking-wide text-white">
                                            <x-icon name="clock" class="size-3.5" /> Coming Soon
                                        </span>
                                    @elseif ($serverStatus = $serverStatuses->get($server->id))
                                        @if ($serverStatus->isOnline())
                                            <span class="flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-2.5 py-1 font-bold text-emerald-400">
                                                <span class="size-2 rounded-full bg-emerald-400 shadow-[0_0_8px_var(--color-emerald-400)]"></span>
                                                {{ number_format($serverStatus->onlineCount(), 0, ',', '.') }} pemain online
                                            </span>
                                        @else
                                            <span class="flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 font-bold text-iron-300">
                                                <span class="size-2 rounded-full bg-iron-500"></span> Offline
                                            </span>
                                        @endif
                                    @endif
                                    <span class="rounded-full bg-white/5 px-2.5 py-1 font-semibold text-iron-300">{{ $server->modes }}</span>
                                    <span class="rounded-full bg-black/25 px-2.5 py-1 font-mono font-bold {{ $style['address'] }}">{{ $server->address }}</span>
                                </div>

                                @if ($isComingSoon)
                                    <span class="btn-block mt-4 w-full bg-white/10 text-iron-300 shadow-none hover:brightness-100 active:translate-y-0 short:mt-3">
                                        <x-icon name="clock" /> Segera Hadir
                                    </span>
                                @else
                                    <span class="btn-block mt-4 w-full short:mt-3 {{ $style['button'] }}">
                                        Masuk ke {{ $server->name }}
                                        <x-icon name="arrow-right" class="transition group-hover:translate-x-1" />
                                    </span>
                                @endif
                            </div>
                        </{{ $tag }}>
                    @endforeach
                </div>
            </main>

            {{-- Bar bawah --}}
            <footer class="mx-auto flex w-full max-w-6xl flex-col items-center justify-between gap-2 px-4 py-4 text-xs text-iron-400 short:py-3 sm:flex-row">
                @if ($discordUrl)
                    <a href="{{ $discordUrl }}" target="_blank" rel="noopener" class="flex items-center gap-2 rounded-full border border-slate-400/30 bg-ink-900/60 px-3 py-1.5 text-iron-200 hover:bg-slate-500/15">
                        <x-icon name="discord" class="text-slate-300" />
                        @if ($discordCounts)
                            <span><span class="font-bold text-slate-300">{{ number_format($discordCounts['members'], 0, ',', '.') }}</span> member · <span class="font-bold text-slate-300">{{ number_format($discordCounts['online'], 0, ',', '.') }}</span> online di Discord</span>
                        @else
                            <span>Gabung Discord</span>
                        @endif
                    </a>
                @else
                    <span></span>
                @endif
                <div class="flex flex-col items-center gap-1 sm:items-end">
                    <nav class="flex flex-wrap justify-center gap-x-4 gap-y-1" aria-label="Halaman legal">
                        @foreach (\App\LegalPage::cases() as $legalPage)
                            <a href="{{ route('legal.show', $legalPage) }}" class="hover:text-white">{{ $legalPage->title() }}</a>
                        @endforeach
                    </nav>
                    <p>© 2021 – {{ date('Y') }} Evertale Network · Not affiliated with Mojang or Microsoft.</p>
                </div>
            </footer>
        </div>
    </body>
</html>
