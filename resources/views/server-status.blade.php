{{--
    Status Server EvertaleMC (ServerStatusController@show). Data dari plugin EvertaleWebStatistic:
    pemain online (avatar dari skin, rank), dan ekonomi (total uang + top saldo). TPS/MSPT hanya di admin.
    @var \App\Models\Server $server
    @var \App\Services\ServerStatus $serverStatus
    @var list<array{name: string, isBedrock: bool, rankGroup: ?string, rankImageUrl: ?string, prefixHtml: \Illuminate\Support\HtmlString, avatarUrl: string}> $players
    @var array{total: ?float, top: list<array{position: int, name: string, balance: ?float, rankGroup: ?string, rankImageUrl: ?string, avatarUrl: string}>, receivedAt: \Illuminate\Support\Carbon, isStale: bool}|null $economy
--}}
@php
    $isOnline = $serverStatus->isOnline();
    $lastStatusAt = $serverStatus->lastStatusAt();
    $maxPlayers = $serverStatus->maxPlayers();
    $formatMoney = fn (?float $amount): string => $amount === null ? '—' : '$'.number_format($amount, 0, ',', '.');
@endphp

<x-layouts.app title="Status Server — EvertaleMC" active="status">
    <div class="mx-auto max-w-6xl px-4 pt-8 pb-20">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-4xl text-white sm:text-5xl">Status Server</h1>
                <p class="mt-2 text-iron-300">Siapa saja yang sedang main di {{ $server->name }}, dan siapa yang paling kaya.</p>
            </div>

            <div class="flex items-center gap-3 text-sm">
                @if ($isOnline)
                    <span class="relative flex size-2.5 shrink-0">
                        <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60 motion-reduce:hidden"></span>
                        <span class="relative inline-flex size-2.5 rounded-full bg-emerald-400"></span>
                    </span>
                    <span class="text-iron-200">
                        <span class="font-bold text-white">Online</span> ·
                        {{ number_format($serverStatus->onlineCount(), 0, ',', '.') }}{{ $maxPlayers ? ' / '.number_format($maxPlayers, 0, ',', '.') : '' }} pemain
                    </span>
                @else
                    <span class="size-2.5 shrink-0 rounded-full bg-iron-500"></span>
                    <span class="text-iron-300">
                        <span class="font-bold text-white">Offline</span>
                        @if ($lastStatusAt)
                            · terakhir terlihat <time datetime="{{ $lastStatusAt->toIso8601String() }}" title="{{ $lastStatusAt->format('d M Y H:i') }}">{{ $lastStatusAt->diffForHumans() }}</time>
                        @endif
                    </span>
                @endif
            </div>
        </header>

        <div class="mt-10 grid gap-10 lg:grid-cols-[1fr_20rem] lg:gap-12">
            {{-- ============ PEMAIN ONLINE ============ --}}
            <section aria-labelledby="online-heading" class="min-w-0">
                <h2 id="online-heading" class="flex items-baseline justify-between gap-3 border-b border-white/10 pb-3">
                    <span class="font-display text-2xl text-white">Pemain online</span>
                    @if ($isOnline)
                        <span class="text-sm text-iron-400">{{ count($players) }} pemain</span>
                    @endif
                </h2>

                @if (! $serverStatus->hasStatusData())
                    <p class="py-10 text-center text-sm text-iron-400">Data server belum tersedia. Halaman ini terisi otomatis setelah server mengirim data.</p>
                @elseif (! $isOnline)
                    <p class="py-10 text-center text-sm text-iron-400">Server sedang offline atau restart. Biasanya cuma sebentar, coba buka lagi beberapa menit lagi.</p>
                @elseif ($players === [])
                    <p class="py-10 text-center text-sm text-iron-400">Belum ada yang main. Jadi yang pertama masuk!</p>
                @else
                    <ul class="mt-2 grid gap-x-6 sm:grid-cols-2">
                        @foreach ($players as $player)
                            <li class="flex min-w-0 items-center gap-3 border-b border-white/5 py-2.5">
                                <img src="{{ $player['avatarUrl'] }}" alt="" width="32" height="32" loading="lazy"
                                    class="size-8 shrink-0 rounded bg-ink-700 [image-rendering:pixelated]">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-white">{{ $player['name'] }}</p>
                                    @if ($player['isBedrock'])
                                        <p class="text-xs text-iron-500">Bedrock</p>
                                    @endif
                                </div>
                                @if ($player['rankImageUrl'])
                                    <img src="{{ $player['rankImageUrl'] }}" alt="{{ $player['rankGroup'] }}" title="{{ $player['rankGroup'] }}"
                                        class="h-8 w-auto shrink-0 [image-rendering:pixelated]" loading="lazy">
                                @elseif ($player['prefixHtml']->toHtml() !== '')
                                    <span class="shrink-0 truncate text-sm font-semibold text-iron-200">{{ $player['prefixHtml'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- ============ EKONOMI ============ --}}
            <section aria-labelledby="economy-heading" class="min-w-0">
                <h2 id="economy-heading" class="border-b border-white/10 pb-3 font-display text-2xl text-white">Top saldo</h2>

                @if ($economy === null)
                    <p class="py-10 text-center text-sm text-iron-400">Data ekonomi belum tersedia.</p>
                @else
                    <ol class="mt-2">
                        @foreach ($economy['top'] as $entry)
                            <li class="flex min-w-0 items-center gap-3 border-b border-white/5 py-2.5">
                                <span @class([
                                    'w-5 shrink-0 text-right font-mono text-sm',
                                    'font-bold text-gold-300' => $entry['position'] <= 3,
                                    'text-iron-500' => $entry['position'] > 3,
                                ])>{{ $entry['position'] }}</span>
                                <img src="{{ $entry['avatarUrl'] }}" alt="" width="24" height="24" loading="lazy"
                                    class="size-6 shrink-0 rounded-sm bg-ink-700 [image-rendering:pixelated]">
                                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-iron-100">{{ $entry['name'] }}</span>
                                <span class="shrink-0 font-mono text-sm font-bold text-gold-300">{{ $formatMoney($entry['balance']) }}</span>
                            </li>
                        @endforeach
                    </ol>

                    <dl class="mt-5 space-y-1.5 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-iron-400">Total uang di server</dt>
                            <dd class="font-mono font-bold text-white">{{ $formatMoney($economy['total']) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-iron-400">Diperbarui</dt>
                            <dd class="text-iron-300"><time datetime="{{ $economy['receivedAt']->toIso8601String() }}" title="{{ $economy['receivedAt']->format('d M Y H:i') }}">{{ $economy['receivedAt']->diffForHumans() }}</time></dd>
                        </div>
                    </dl>
                @endif
            </section>
        </div>
    </div>
</x-layouts.app>
