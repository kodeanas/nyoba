<x-layouts.admin title="Promo Banner" active="promo-banners"
    description="Carousel promo di beranda {{ $adminServer->name }}. Urutan di sini = urutan slide.">
    <x-slot:actions>
        <a href="{{ route('admin.promo-banners.create') }}" class="btn-block bg-gold-400 text-sm text-ink-950">
            <x-icon name="plus" /> Tambah Banner
        </a>
    </x-slot:actions>

    @php
        $statusBadges = [
            'live' => ['Tayang', 'bg-emerald-500/15 text-emerald-400', 'bg-emerald-400'],
            'scheduled' => ['Terjadwal', 'bg-frost-400/15 text-frost-300', 'bg-frost-400'],
            'ended' => ['Berakhir', 'bg-white/5 text-iron-400', 'bg-iron-500'],
            'inactive' => ['Disembunyikan', 'bg-white/5 text-iron-400', 'bg-iron-500'],
        ];
    @endphp

    @if ($banners->isEmpty())
        <div class="card grid place-items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="image" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">Belum ada banner di {{ $adminServer->name }}</h2>
            <p class="mt-1 text-sm text-iron-400">Selama kosong, carousel promo tidak tampil di beranda.</p>
            <a href="{{ route('admin.promo-banners.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Banner
            </a>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($banners as $banner)
                @php [$statusLabel, $statusClass, $statusDot] = $statusBadges[$banner->scheduleStatus()]; @endphp
                <li class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
                    <div class="promo-banner relative grid aspect-2/1 w-full shrink-0 place-items-center overflow-hidden rounded-lg border border-white/8 sm:w-40" data-tone="{{ $banner->tone->value }}">
                        @if ($banner->imageUrl())
                            <img src="{{ $banner->imageUrl() }}" alt="" class="size-full object-contain p-2">
                        @else
                            <x-icon name="image" class="size-6 text-iron-500" />
                        @endif
                        <span class="absolute top-1.5 left-1.5 rounded bg-ink-950/80 px-1.5 font-mono text-[10px] text-iron-300">#{{ $banner->sort_order }}</span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($banner->badge_text)
                                <span class="promo-tone-fill rounded px-1.5 py-0.5 text-[10px] font-black uppercase" data-tone="{{ $banner->badge_tone->value }}">{{ $banner->badge_text }}</span>
                            @endif
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $statusClass }}">
                                <span class="size-1.5 rounded-full {{ $statusDot }}"></span> {{ $statusLabel }}
                            </span>
                        </div>
                        <p class="mt-1.5 truncate font-semibold text-white">
                            {{ $banner->title }}
                            @if ($banner->highlight)
                                <span class="promo-banner-highlight" data-tone="{{ $banner->tone->value }}">{{ $banner->highlight }}</span>
                            @endif
                        </p>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-iron-400">
                            @if ($banner->hasCta())
                                <span class="flex min-w-0 items-center gap-1"><x-icon name="arrow-right" class="size-3.5 shrink-0" /> {{ $banner->cta_label }} → <span class="truncate font-mono text-iron-300">{{ $banner->cta_url }}</span></span>
                            @else
                                <span>Tanpa tombol</span>
                            @endif
                            @if ($banner->starts_at || $banner->ends_at)
                                <span class="flex items-center gap-1"><x-icon name="clock" class="size-3.5" />
                                    {{ $banner->starts_at?->format('d M Y H:i') ?? 'Sekarang' }} – {{ $banner->ends_at?->format('d M Y H:i') ?? 'seterusnya' }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex shrink-0 justify-end gap-2">
                        <a href="{{ route('admin.promo-banners.edit', $banner) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                            <x-icon name="pencil" /> Ubah
                        </a>
                        <form method="POST" action="{{ route('admin.promo-banners.destroy', $banner) }}" data-confirm="Hapus banner {{ $banner->title }}?">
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
        <p class="mt-3 text-xs text-iron-500">Hanya banner berstatus <span class="text-emerald-400">Tayang</span> yang muncul di beranda.</p>
    @endif
</x-layouts.admin>
