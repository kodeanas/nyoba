{{--
    Halaman maintenance (status 503), keseluruhan atau per server. Berdiri sendiri tanpa navbar supaya tidak menautkan halaman yang sedang ditutup.
    @var \App\Models\Server|null $server  null = maintenance keseluruhan
    @var string $message
    @var string|null $until
--}}
@php
    use App\Models\Setting;

    $logoUrl = $server?->logoUrl() ?? Setting::imageUrl(Setting::NETWORK_LOGO);
    $siteName = $server?->name ?? 'Evertale Network';
    $discordUrl = Setting::get(Setting::SOCIAL_DISCORD_URL);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">

        <title>Sedang Maintenance — {{ $siteName }}</title>
        <link rel="icon" href="{{ Setting::imageUrl(Setting::NETWORK_ICON) }}" type="image/png">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <div class="page-backdrop relative isolate flex min-h-dvh flex-col items-center justify-center px-4 py-12 text-center">
            <div class="pixel-grid pointer-events-none absolute inset-0 -z-10"></div>

            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="h-24 w-auto max-w-xs object-contain drop-shadow-[0_12px_30px_rgb(0_0_0/0.6)] sm:h-28">
            @endif

            <span class="mt-8 inline-flex items-center gap-2 rounded-full bg-gold-400/15 px-3 py-1 text-xs font-bold uppercase tracking-widest text-gold-300">
                <x-icon name="construction" class="size-4" /> Maintenance
            </span>
            <h1 class="mt-4 font-display text-3xl text-white sm:text-4xl">Sedang dalam perbaikan</h1>
            <p class="mt-3 max-w-lg text-iron-300">{{ $message }}</p>

            @if ($until)
                <p class="mt-5 inline-flex items-center gap-2 rounded-lg border border-white/10 bg-ink-900/70 px-4 py-2 text-sm text-iron-200">
                    <x-icon name="clock" class="text-gold-300" /> Perkiraan selesai: <span class="font-semibold text-white">{{ $until }}</span>
                </p>
            @endif

            @if ($discordUrl)
                <a href="{{ $discordUrl }}" target="_blank" rel="noopener" class="mt-8 flex items-center gap-2 rounded-full border border-slate-400/30 bg-ink-900/60 px-4 py-2 text-sm font-semibold text-iron-100 hover:bg-slate-500/15">
                    <x-icon name="discord" class="text-slate-300" /> Pantau info terbaru di Discord
                </a>
            @endif
        </div>
    </body>
</html>
