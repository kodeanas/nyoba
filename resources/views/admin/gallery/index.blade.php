{{--
    Daftar postingan gallery server aktif.
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\GalleryPost> $posts
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\GalleryAlbum> $albums
    @var string|null $status  published | scheduled | draft | null (semua)
    @var int|null $albumId
    @var string $search
--}}
@php
    use Illuminate\Support\Str;

    $tabs = [null => 'Semua', 'published' => 'Terbit', 'scheduled' => 'Terjadwal', 'draft' => 'Draft'];
    $statusBadges = [
        'published' => ['Terbit', 'bg-emerald-500/15 text-emerald-400', 'bg-emerald-400'],
        'scheduled' => ['Terjadwal', 'bg-frost-400/15 text-frost-300', 'bg-frost-400'],
        'draft' => ['Draft', 'bg-white/5 text-iron-400', 'bg-iron-500'],
    ];
    $commentBadges = [
        'open' => null,
        'until' => 'text-gold-300',
        'closed' => 'text-iron-500',
    ];
@endphp

<x-layouts.admin title="Gallery" active="gallery" description="Postingan gallery {{ $adminServer->name }}: foto (otomatis WebP) dan video YouTube.">
    <x-slot:actions>
        <a href="{{ route('admin.gallery-albums.index') }}" class="inline-flex items-center gap-2 rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-100 transition hover:bg-white/10">
            <x-icon name="folder" /> Album
        </a>
        <a href="{{ route('admin.gallery-comments.index') }}" class="inline-flex items-center gap-2 rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-100 transition hover:bg-white/10">
            <x-icon name="message" /> Komentar
        </a>
        <a href="{{ route('admin.gallery.create') }}" class="btn-block bg-gold-400 text-sm text-ink-950">
            <x-icon name="plus" /> Tambah Postingan
        </a>
    </x-slot:actions>

    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav aria-label="Status postingan" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
            @foreach ($tabs as $tabValue => $tabLabel)
                @php $isSelected = ($tabValue ?: null) === $status; @endphp
                <a href="{{ route('admin.gallery.index', array_filter(['status' => $tabValue, 'album' => $albumId, 'cari' => $search])) }}"
                    @if ($isSelected) aria-current="page" @endif
                    @class([
                        'inline-flex shrink-0 items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold transition',
                        'border-gold-400 bg-gold-400/10 text-gold-200' => $isSelected,
                        'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => ! $isSelected,
                    ])>{{ $tabLabel }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.gallery.index') }}" role="search" class="flex gap-2 lg:w-[28rem]">
            @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
            <label for="album" class="sr-only">Album</label>
            <select id="album" name="album" class="admin-input mt-0 w-40 shrink-0" data-auto-submit>
                <option value="">Semua album</option>
                @foreach ($albums as $album)
                    <option value="{{ $album->id }}" @selected($album->id === $albumId)>{{ $album->name }}</option>
                @endforeach
            </select>
            <label for="cari" class="sr-only">Cari keterangan atau nickname</label>
            <input id="cari" name="cari" type="search" value="{{ $search }}" placeholder="Cari keterangan / nickname" class="admin-input mt-0">
        </form>
    </div>

    @if ($posts->isEmpty())
        <div class="card grid place-items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="grid" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">{{ $search !== '' ? "Tidak ada postingan \"{$search}\"" : 'Belum ada postingan' }}</h2>
            <p class="mt-1 text-sm text-iron-400">Postingan yang terbit tampil di halaman Gallery, terbaru di kiri atas.</p>
            <a href="{{ route('admin.gallery.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Postingan
            </a>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($posts as $post)
                @php
                    [$statusLabel, $statusClass, $statusDot] = $statusBadges[$post->publicationStatus()];
                    $commentsMode = $post->commentsMode();
                @endphp
                <li class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
                    <div class="relative grid size-24 shrink-0 place-items-center overflow-hidden rounded-lg border border-white/8 bg-ink-950">
                        @if ($post->cover)
                            <img src="{{ $post->cover->thumbnailUrl() }}" alt="" class="size-full object-cover">
                        @else
                            <x-icon name="image" class="size-6 text-iron-500" />
                        @endif
                        @if ($post->media_count > 1)
                            <span class="absolute right-1 bottom-1 rounded bg-ink-950/80 px-1.5 text-[10px] font-bold text-white">{{ $post->media_count }} media</span>
                        @endif
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-bold {{ $statusClass }}">
                                <span class="size-1.5 rounded-full {{ $statusDot }}"></span> {{ $statusLabel }}
                            </span>
                            @if ($post->album)
                                <span class="rounded-full bg-white/5 px-2.5 py-0.5 text-xs font-semibold text-iron-200">{{ $post->album->name }}</span>
                            @endif
                            @if ($post->is_pinned)
                                <span class="inline-flex items-center gap-1 text-xs font-semibold text-gold-300"><x-icon name="pin" class="size-3.5" /> Dipin</span>
                            @endif
                            @if ($commentsMode === 'until')
                                <span class="text-xs {{ $commentBadges['until'] }}">Komentar sampai {{ $post->comments_close_at->format('d M Y H:i') }}</span>
                            @elseif ($commentsMode === 'closed')
                                <span class="text-xs {{ $commentBadges['closed'] }}">Komentar ditutup</span>
                            @endif
                        </div>
                        <p class="mt-1.5 line-clamp-2 text-sm text-white">{{ Str::limit($post->caption, 160) }}</p>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-iron-400">
                            <span class="font-mono text-iron-500">#{{ $post->id }}</span>
                            @if ($post->builder_name)
                                <span>build oleh <span class="text-iron-200">{{ $post->builder_name }}</span></span>
                            @endif
                            @if ($post->published_at)
                                <span class="flex items-center gap-1"><x-icon name="clock" class="size-3.5" /> {{ $post->published_at->format('d M Y H:i') }}</span>
                            @endif
                            <span class="flex items-center gap-1"><x-icon name="message" class="size-3.5" /> {{ $post->comments_count }}</span>
                            <span class="flex items-center gap-1"><x-icon name="heart" class="size-3.5" /> {{ $post->likes_count }}</span>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap justify-end gap-2">
                        @if ($post->isPublished())
                            <a href="{{ route('server.gallery.show', ['server' => $adminServer, 'galleryPost' => $post]) }}" target="_blank" rel="noopener"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                                <x-icon name="external" /> Lihat
                            </a>
                        @endif
                        <a href="{{ route('admin.gallery.edit', $post) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                            <x-icon name="pencil" /> Ubah
                        </a>
                        <form method="POST" action="{{ route('admin.gallery.destroy', $post) }}" data-confirm="Hapus postingan #{{ $post->id }} beserta foto, like, dan komentarnya?">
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
