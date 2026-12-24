{{--
    Halaman Vote: Vote Party (dummy) di atas, daftar situs vote (diatur admin), dan cara vote.
    @var \App\Models\Server $server
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\VoteSite> $voteSites
    @var array{isAvailable: bool, current: int, target: int, isReached: bool, percent: int, remaining: int, voterRewards: list<string>, recentVoters: list<string>} $voteParty
--}}
@php
    use App\Models\VoteSite;
@endphp

<x-layouts.app :title="'Vote — '.\App\Models\Server::current()?->name" active="vote">
    <div class="mx-auto max-w-6xl px-4 pt-6 pb-16">
        <p class="text-xs font-bold uppercase tracking-[0.25em] text-emerald-400">{{ $server->name }}</p>
        <h1 class="font-display text-4xl text-white sm:text-5xl">Vote Server</h1>
        <p class="mt-1 max-w-2xl text-sm text-iron-400">Vote tiap hari di semua situs di bawah: kamu dapat hadiah, server makin terkenal, dan Vote Party makin dekat.</p>

        {{-- ============ VOTE PARTY ============ --}}
        <section @class([
            'card mt-6 grid gap-6 overflow-hidden p-5 sm:p-6 lg:grid-cols-[1.2fr_1fr]',
            'border-emerald-500/50! shadow-[0_0_40px_rgb(69_179_86/0.2)]' => $voteParty['isReached'],
        ]) aria-labelledby="vote-party-heading">
            <div>
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 id="vote-party-heading" class="flex items-center gap-2 font-display text-2xl text-white"><x-icon name="target" class="size-6 text-emerald-400" /> Target Vote Party</h2>
                    @if ($voteParty['isReached'])
                        <span class="flex items-center gap-1.5 rounded-full bg-emerald-500 px-2.5 py-1 text-xs font-black uppercase text-ink-950"><x-icon name="check" class="size-3.5" /> Tercapai</span>
                    @elseif ($voteParty['isAvailable'])
                        <span class="flex items-center gap-1.5 rounded-full bg-gold-500/15 px-2.5 py-1 text-xs font-bold uppercase text-gold-300"><span class="size-2 animate-pulse rounded-full bg-gold-400"></span> Berjalan</span>
                    @endif
                </div>
                <x-vote-party-progress :vote-party="$voteParty" />
            </div>
            <div class="flex flex-col gap-4">
                <x-vote-rewards :rewards="$voteParty['voterRewards']" />
                <div class="flex items-center gap-3">
                    <div class="flex -space-x-2">
                        @foreach ($voteParty['recentVoters'] as $voter)
                            <img src="https://mc-heads.net/avatar/{{ $voter }}/32" alt="{{ $voter }}" title="{{ $voter }}" width="32" height="32"
                                class="size-8 rounded border-2 border-ink-900 bg-ink-700 [image-rendering:pixelated]" loading="lazy">
                        @endforeach
                    </div>
                    <p class="text-xs text-iron-400">baru saja vote</p>
                </div>
            </div>
        </section>

        <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_20rem]">
            {{-- ============ SITUS VOTE ============ --}}
            <section class="min-w-0" aria-labelledby="vote-sites-heading">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="vote-sites-heading" class="font-display text-3xl text-white">Situs Vote</h2>
                        <p class="text-sm text-iron-400">{{ $voteSites->count() }} situs · tiap situs = 1 vote & 1 hadiah.</p>
                    </div>
                </div>

                @if ($voteSites->isEmpty())
                    <div class="card mt-4 grid place-items-center px-6 py-14 text-center">
                        <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300"><x-icon name="vote" class="size-7" /></span>
                        <h3 class="mt-4 font-display text-xl text-white">Situs vote segera hadir</h3>
                        <p class="mt-1 text-sm text-iron-400">Server sedang didaftarkan ke situs-situs vote. Cek lagi nanti, ya!</p>
                    </div>
                @else
                    <ol class="mt-4 space-y-3">
                        @foreach ($voteSites as $voteSite)
                            <li class="card flex flex-col gap-4 p-4 transition hover:border-emerald-500/40 sm:flex-row sm:items-center sm:p-5">
                                <div class="flex min-w-0 flex-1 items-center gap-4">
                                    <span class="relative grid size-14 shrink-0 place-items-center overflow-hidden rounded-xl bg-ink-950 ring-1 ring-white/10">
                                        @if ($voteSite->logoUrl())
                                            <img src="{{ $voteSite->logoUrl() }}" alt="" class="size-full object-contain p-1.5" loading="lazy">
                                        @else
                                            <span class="font-display text-2xl text-emerald-400">{{ mb_strtoupper(mb_substr($voteSite->name, 0, 1)) }}</span>
                                        @endif
                                        <span class="absolute top-0 left-0 grid size-5 place-items-center rounded-br-lg bg-emerald-500 font-mono text-[11px] font-black text-ink-950">{{ $loop->iteration }}</span>
                                    </span>
                                    <div class="min-w-0">
                                        <h3 class="truncate text-lg font-bold text-white">{{ $voteSite->name }}</h3>
                                        <p class="truncate font-mono text-xs text-iron-500">{{ $voteSite->host() }}</p>
                                        @if ($voteSite->description)
                                            <p class="mt-1 text-sm text-iron-300">{{ $voteSite->description }}</p>
                                        @endif
                                        <div class="mt-2 flex flex-wrap gap-1.5 text-[11px] font-semibold">
                                            <span class="inline-flex items-center gap-1 rounded-full bg-white/5 px-2 py-0.5 text-iron-300"><x-icon name="clock" class="size-3" /> Vote {{ $voteSite->cooldownLabel() }}</span>
                                        </div>
                                    </div>
                                </div>
                                <a href="{{ $voteSite->vote_url }}" target="_blank" rel="noopener"
                                    class="btn-block shrink-0 bg-emerald-500 px-6 py-3 text-ink-950 sm:w-40">
                                    <x-icon name="vote" /> Vote <x-icon name="external" class="size-3.5" />
                                </a>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            {{-- ============ CARA VOTE ============ --}}
            <aside>
                <section class="card p-5 lg:sticky lg:top-20" aria-labelledby="cara-vote-heading">
                    <h2 id="cara-vote-heading" class="flex items-center gap-2 font-display text-2xl text-white"><x-icon name="help" class="size-6 text-emerald-400" /> Cara vote</h2>
                    <ol class="mt-4 space-y-4 text-sm text-iron-300">
                        <li class="flex gap-3">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-500/15 font-mono text-xs font-bold text-emerald-300">1</span>
                            <span>Klik tombol <span class="font-semibold text-white">Vote</span> di setiap situs — halaman situs terbuka di tab baru.</span>
                        </li>
                        <li class="flex gap-3">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-500/15 font-mono text-xs font-bold text-emerald-300">2</span>
                            <span>
                                Isi nickname Minecraft kamu. Pemain <span class="font-semibold text-white">Bedrock Edition</span> wajib memberi titik di depan nama.
                                <span class="mt-2 flex items-center gap-2 rounded-lg bg-ink-950 px-3 py-2 font-mono text-xs">
                                    <span class="text-iron-500">Contoh:</span> <span class="font-bold text-gold-300">{{ VoteSite::BEDROCK_PREFIX }}chesiremate</span>
                                </span>
                            </span>
                        </li>
                        <li class="flex gap-3">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-500/15 font-mono text-xs font-bold text-emerald-300">3</span>
                            <span>Selesaikan captcha, lalu kirim vote.</span>
                        </li>
                    </ol>
                    <p class="mt-5 flex items-start gap-2 rounded-lg border border-gold-500/30 bg-gold-500/10 px-3 py-2.5 text-sm text-gold-200">
                        <x-icon name="alert" class="mt-0.5 shrink-0" />
                        <span>Kamu <span class="font-bold">harus sedang online di server</span> supaya hadiah vote masuk.</span>
                    </p>
                </section>
            </aside>
        </div>
    </div>
</x-layouts.app>
