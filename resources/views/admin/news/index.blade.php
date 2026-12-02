{{--
    Daftar berita (global untuk semua server).
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\NewsPost> $posts
    @var string|null $status  published | scheduled | draft | null (semua)
    @var string $search
--}}
@php
    $tabs = [null => 'Semua', 'published' => 'Terbit', 'scheduled' => 'Terjadwal', 'draft' => 'Draft'];
    $statusBadges = [
        'published' => ['Terbit', 'bg-emerald-500/15 text-emerald-400', 'bg-emerald-400'],
        'scheduled' => ['Terjadwal', 'bg-frost-400/15 text-frost-300', 'bg-frost-400'],
        'draft' => ['Draft', 'bg-white/5 text-iron-400', 'bg-iron-500'],
    ];
@endphp

<x-layouts.admin title="Berita" active="news" description="Berita & pengumuman — tampil di semua server.">
    <x-slot:actions>
        <a href="{{ route('admin.news.create') }}" class="btn-block bg-gold-400 text-sm text-ink-950">
            <x-icon name="plus" /> Tulis Berita
        </a>
    </x-slot:actions>

    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav aria-label="Status berita" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
            @foreach ($tabs as $tabValue => $tabLabel)
                @php $isSelected = ($tabValue ?: null) === $status; @endphp
                <a href="{{ route('admin.news.index', array_filter(['status' => $tabValue, 'cari' => $search])) }}"
                    @if ($isSelected) aria-current="page" @endif
                    @class([
                        'inline-flex shrink-0 items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold transition',
                        'border-gold-400 bg-gold-400/10 text-gold-200' => $isSelected,
                        'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => ! $isSelected,
                    ])>{{ $tabLabel }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.news.index') }}" role="search" class="lg:w-80">
            @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
            <label for="cari" class="sr-only">Cari judul berita</label>
            <input id="cari" name="cari" type="search" value="{{ $search }}" placeholder="Cari judul berita" class="admin-input mt-0">
        </form>
    </div>

    @if ($posts->isEmpty())
        <div class="card grid place-items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="newspaper" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">{{ $search !== '' ? "Tidak ada berita \"{$search}\"" : 'Belum ada berita' }}</h2>
            <p class="mt-1 text-sm text-iron-400">Berita yang terbit tampil di beranda dan halaman Berita.</p>
            <a href="{{ route('admin.news.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tulis Berita
            </a>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($posts as $post)
                @php [$statusLabel, $statusClass, $statusDot] = $statusBadges[$post->publicationStatus()]; @endphp
                <li class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
                    <div class="grid aspect-video w-full shrink-0 place-items-center overflow-hidden rounded-lg border border-white/8 bg-ink-950 sm:w-36">
                        @if ($post->coverUrl())
                            <img src="{{ $post->coverUrl() }}" alt="" class="size-full object-cover">
                        @else
                            <x-icon name="newspaper" class="size-6 text-iron-500" />
                        @endif
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded px-1.5 py-0.5 text-[10px] font-black uppercase {{ $post->tag->badgeClass() }}">{{ $post->tag->label() }}</span>
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $statusClass }}">
                                <span class="size-1.5 rounded-full {{ $statusDot }}"></span> {{ $statusLabel }}
                            </span>
                            @if ($post->is_pinned)
                                <span class="inline-flex items-center gap-1 text-xs font-semibold text-gold-300"><x-icon name="pin" class="size-3.5" /> Dipin</span>
                            @endif
                            @unless ($post->comments_enabled)
                                <span class="text-xs text-iron-500">Komentar ditutup</span>
                            @endunless
                        </div>
                        <p class="mt-1.5 truncate font-semibold text-white">{{ $post->title }}</p>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-iron-400">
                            <span>oleh <span class="text-iron-200">{{ $post->author_name }}</span></span>
                            @if ($post->published_at)
                                <span class="flex items-center gap-1"><x-icon name="clock" class="size-3.5" /> {{ $post->published_at->format('d M Y H:i') }}</span>
                            @endif
                            <span class="flex items-center gap-1"><x-icon name="eye" class="size-3.5" /> {{ number_format($post->views_count, 0, ',', '.') }}</span>
                            <span class="flex items-center gap-1"><x-icon name="message" class="size-3.5" /> {{ $post->comments_count }}</span>
                            <span class="flex items-center gap-1"><x-icon name="heart" class="size-3.5" /> {{ $post->likes_count }}</span>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap justify-end gap-2">
                        @if ($post->isPublished())
                            <a href="{{ route('evertalemc.news.show', $post) }}" target="_blank" rel="noopener"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                                <x-icon name="external" /> Lihat
                            </a>
                        @endif
                        <a href="{{ route('admin.news.edit', $post) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                            <x-icon name="pencil" /> Ubah
                        </a>
                        <form method="POST" action="{{ route('admin.news.destroy', $post) }}" data-confirm="Hapus berita {{ $post->title }} beserta semua komentarnya?">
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

        <div class="mt-5">{{ $posts->links() }}</div>
    @endif
</x-layouts.admin>
