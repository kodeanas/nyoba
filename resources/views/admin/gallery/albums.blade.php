{{--
    Album gallery server aktif. Urutan kecil tampil lebih dulu sebagai filter di halaman Gallery.
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\GalleryAlbum> $albums  dengan posts_count
--}}
<x-layouts.admin title="Album Gallery" active="gallery" description="Album = filter di halaman Gallery {{ $adminServer->name }}. Menghapus album tidak menghapus postingannya.">
    <x-slot:actions>
        <a href="{{ route('admin.gallery.index') }}" class="inline-flex items-center gap-2 rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-100 transition hover:bg-white/10">
            <x-icon name="grid" /> Postingan
        </a>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-[22rem_1fr]">
        <form method="POST" action="{{ route('admin.gallery-albums.store') }}" class="card h-fit space-y-4 p-5 sm:p-6" novalidate>
            @csrf
            <h2 class="font-display text-xl text-white">Tambah album</h2>
            <div>
                <label for="name" class="admin-label">Nama album</label>
                <input id="name" name="name" type="text" maxlength="40" value="{{ old('name') }}" required placeholder="mis. Build Pemain"
                    class="admin-input" @error('name') aria-invalid="true" @enderror>
                @error('name') <p class="admin-error">{{ $message }}</p> @enderror
                @error('slug') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="sort_order" class="admin-label">Urutan <span class="font-normal text-iron-500">(opsional)</span></label>
                <input id="sort_order" name="sort_order" type="number" min="0" max="999" value="{{ old('sort_order') }}" placeholder="Paling akhir" class="admin-input">
            </div>
            <button type="submit" class="btn-block w-full bg-gold-400 text-sm text-ink-950"><x-icon name="plus" /> Tambah album</button>
        </form>

        @if ($albums->isEmpty())
            <div class="card grid place-items-center px-6 py-16 text-center">
                <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300"><x-icon name="folder" class="size-7" /></span>
                <h2 class="mt-4 font-display text-xl text-white">Belum ada album</h2>
                <p class="mt-1 text-sm text-iron-400">Contoh: Spawn, Event, Build Pemain, Video.</p>
            </div>
        @else
            <ul class="card divide-y divide-white/5">
                @foreach ($albums as $album)
                    <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                        <form method="POST" action="{{ route('admin.gallery-albums.update', $album) }}" class="flex min-w-0 flex-1 items-center gap-2">
                            @csrf
                            @method('PUT')
                            <label class="sr-only" for="album-order-{{ $album->id }}">Urutan</label>
                            <input id="album-order-{{ $album->id }}" name="sort_order" type="number" min="0" max="999" value="{{ $album->sort_order }}" title="Urutan"
                                class="admin-input mt-0 w-16 shrink-0 text-center">
                            <label class="sr-only" for="album-name-{{ $album->id }}">Nama album</label>
                            <input id="album-name-{{ $album->id }}" name="name" type="text" maxlength="40" value="{{ $album->name }}" required class="admin-input mt-0 min-w-0">
                            <button type="submit" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                                <x-icon name="check" /> Simpan
                            </button>
                        </form>
                        <div class="flex shrink-0 items-center justify-end gap-3">
                            <a href="{{ route('admin.gallery.index', ['album' => $album->id]) }}" class="text-xs text-iron-400 hover:text-white">{{ $album->posts_count }} postingan</a>
                            <form method="POST" action="{{ route('admin.gallery-albums.destroy', $album) }}" data-confirm="Hapus album {{ $album->name }}? Postingannya tetap ada tanpa album.">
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
    </div>
</x-layouts.admin>
