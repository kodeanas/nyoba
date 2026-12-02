{{--
    Halaman login panel admin (/dapur-belakang/login). Tidak ditautkan dari halaman publik mana pun.
--}}
@php
    use App\Models\Setting;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">

        <title>Masuk — Dapur Belakang</title>
        <link rel="icon" href="{{ Setting::imageUrl(Setting::NETWORK_ICON) }}" type="image/png">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="grid min-h-screen place-items-center bg-ink-950 px-4 py-10">
        <main class="w-full max-w-sm">
            <div class="flex items-center gap-3">
                <img src="{{ Setting::imageUrl(Setting::NETWORK_ICON) }}" alt="" class="h-10 w-auto">
                <div>
                    <p class="font-display text-xl leading-tight text-white">Dapur Belakang</p>
                    <p class="text-xs text-iron-400">Evertale Network</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.login.store') }}" class="mt-8 space-y-5" novalidate>
                @csrf

                <h1 class="text-lg font-bold text-white">Masuk ke panel admin</h1>

                @if ($errors->any())
                    <p class="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2.5 text-sm text-red-300" role="alert">
                        {{ $errors->first() }}
                    </p>
                @endif

                <div>
                    <label for="email" class="admin-label">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                        @class(['admin-input', 'border-red-500/60' => $errors->has('email')])>
                </div>

                <div>
                    <label for="password" class="admin-label">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required
                        @class(['admin-input', 'border-red-500/60' => $errors->has('password')])>
                </div>

                <label class="flex cursor-pointer items-center gap-2 text-sm text-iron-300">
                    <input type="checkbox" name="remember" value="1" class="size-4 rounded border-white/20 bg-ink-900 accent-gold-400" @checked(old('remember'))>
                    Ingat saya di perangkat ini
                </label>

                <button type="submit" class="btn-block w-full bg-gold-400 py-3 text-ink-950">Masuk</button>
            </form>
        </main>
    </body>
</html>
