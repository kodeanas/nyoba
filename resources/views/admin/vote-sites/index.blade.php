{{--
    Situs vote server aktif. Urutan di sini = urutan di halaman Vote (2 teratas juga di beranda).
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\VoteSite> $voteSites
--}}
<x-layouts.admin title="Vote Website" active="vote-sites"
    description="Situs vote {{ $adminServer->name }}. Tampil di halaman Vote, beranda, dan footer. Target Vote Party & Top Voter masih data contoh.">
    <x-slot:actions>
        <a href="{{ route('admin.vote-sites.create') }}" class="btn-block bg-gold-400 text-sm text-ink-950">
            <x-icon name="plus" /> Tambah Situs
        </a>
    </x-slot:actions>

    @if ($voteSites->isEmpty())
        <div class="card grid place-items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="vote" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">Belum ada situs vote di {{ $adminServer->name }}</h2>
            <p class="mt-1 text-sm text-iron-400">Daftarkan server ke situs vote, lalu tempel link vote-nya di sini.</p>
            <a href="{{ route('admin.vote-sites.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Situs
            </a>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($voteSites as $voteSite)
                <li class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
                    <div class="flex min-w-0 flex-1 items-center gap-4">
                        <span class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-xl bg-ink-950 ring-1 ring-white/10">
                            @if ($voteSite->logoUrl())
                                <img src="{{ $voteSite->logoUrl() }}" alt="" class="size-full object-contain p-1">
                            @else
                                <span class="font-display text-xl text-emerald-400">{{ mb_strtoupper(mb_substr($voteSite->name, 0, 1)) }}</span>
                            @endif
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold text-white">{{ $voteSite->name }}</p>
                                <span class="font-mono text-xs text-iron-500">#{{ $voteSite->sort_order }}</span>
                                @unless ($voteSite->is_active)
                                    <span class="rounded-full bg-white/5 px-2.5 py-0.5 text-xs font-bold text-iron-400">Disembunyikan</span>
                                @endunless
                            </div>
                            <a href="{{ $voteSite->vote_url }}" target="_blank" rel="noopener" class="block truncate font-mono text-xs text-iron-400 hover:text-white">{{ $voteSite->vote_url }}</a>
                            <p class="text-xs text-iron-500">Vote {{ $voteSite->cooldownLabel() }}</p>
                        </div>
                    </div>

                    <div class="flex shrink-0 justify-end gap-2">
                        <a href="{{ route('admin.vote-sites.edit', $voteSite) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                            <x-icon name="pencil" /> Ubah
                        </a>
                        <form method="POST" action="{{ route('admin.vote-sites.destroy', $voteSite) }}" data-confirm="Hapus situs vote {{ $voteSite->name }}?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-300 transition hover:bg-red-500/20">
                                <x-icon name="trash" /> Hapus
                            </button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
