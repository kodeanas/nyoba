{{--
    Form tambah/ubah postingan gallery. Foto baru dikompres otomatis ke WebP; video cukup link YouTube (satu per baris).
    @var \App\Models\GalleryPost $post
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\GalleryAlbum> $albums
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
--}}
@php
    use App\Http\Requests\Admin\GalleryPostRequest;
    use App\Models\GalleryPost;

    $selectedStatus = old('status', $post->exists && $post->published_at === null ? 'draft' : 'publish');
    $publishedAtValue = old('published_at', ($post->published_at ?? now())->format('Y-m-d\TH:i'));
    $selectedCommentsMode = old('comments_mode', $post->exists ? $post->commentsMode() : 'open');
    $commentsCloseAtValue = old('comments_close_at', $post->commentsMode() === 'until' ? $post->comments_close_at->format('Y-m-d\TH:i') : now()->addWeek()->format('Y-m-d\TH:i'));
    $existingMedia = $post->exists ? $post->media : collect();
    $maxImageMegabytes = GalleryPostRequest::MAX_IMAGE_KILOBYTES / 1024;
    $commentModes = [
        'open' => ['Dibuka', 'Selalu bisa komentar'],
        'until' => ['Sampai tanggal', 'Tutup otomatis'],
        'closed' => ['Ditutup', 'Tidak bisa komentar'],
    ];
    $toggleClass = 'relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5';
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-[1fr_22rem]" novalidate>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="min-w-0 space-y-6">
        {{-- Media --}}
        <section class="card space-y-5 p-5 sm:p-6">
            <div>
                <h2 class="font-display text-xl text-white">Foto & video</h2>
                <p class="mt-1 text-sm text-iron-400">
                    Maksimal <strong class="text-gold-300">{{ GalleryPost::MAX_MEDIA }}</strong> per postingan. Urutan pertama jadi sampul di grid (dipotong persegi).
                    Foto otomatis dikompres ke WebP.
                </p>
            </div>

            @if ($existingMedia->isNotEmpty())
                <div>
                    <p class="admin-label">Media saat ini</p>
                    <ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($existingMedia as $media)
                            <li class="overflow-hidden rounded-lg border border-white/10 bg-ink-950 has-checked:border-red-500/60 has-checked:opacity-60">
                                <div class="relative aspect-square">
                                    <img src="{{ $media->thumbnailUrl() }}" alt="" class="size-full object-cover" loading="lazy">
                                    @if ($media->isVideo())
                                        <span class="absolute top-1.5 left-1.5 inline-flex items-center gap-1 rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-bold text-white"><x-icon name="play" class="size-3 fill-current" /> YouTube</span>
                                    @endif
                                    @if ($loop->first)
                                        <span class="absolute top-1.5 right-1.5 rounded bg-gold-400 px-1.5 py-0.5 text-[10px] font-black uppercase text-ink-950">Sampul</span>
                                    @endif
                                </div>
                                <div class="flex items-center justify-between gap-2 p-2">
                                    <label class="flex items-center gap-1.5 text-xs text-iron-400">
                                        Urutan
                                        <input type="number" name="media[{{ $media->id }}][sort_order]" value="{{ old("media.{$media->id}.sort_order", $media->sort_order) }}" min="0" max="999"
                                            class="w-14 rounded-md border border-white/10 bg-ink-900 px-1.5 py-1 text-center text-xs text-white focus:border-gold-400 focus:outline-none">
                                    </label>
                                    <label class="flex cursor-pointer items-center gap-1 text-xs text-red-300">
                                        <input type="checkbox" name="media[{{ $media->id }}][remove]" value="1" class="size-3.5 accent-red-500" @checked(old("media.{$media->id}.remove"))> Hapus
                                    </label>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <p class="admin-hint">Angka urutan kecil tampil lebih dulu.</p>
                </div>
            @endif

            <div data-gallery-upload>
                <p class="admin-label">{{ $existingMedia->isNotEmpty() ? 'Tambah foto' : 'Foto' }}</p>
                <label class="mt-2 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-white/15 bg-ink-950/60 px-4 py-8 text-center transition hover:border-gold-400/60 has-focus-visible:ring-2 has-focus-visible:ring-gold-300 has-aria-invalid:border-red-500/70">
                    <x-icon name="image" class="size-7 text-iron-400" />
                    <span class="text-sm font-semibold text-iron-100">Pilih foto (bisa beberapa sekaligus)</span>
                    <span class="text-xs text-iron-500">JPG, PNG, atau WebP · maks {{ $maxImageMegabytes }} MB per foto</span>
                    <input type="file" name="images[]" multiple accept="image/png,image/jpeg,image/webp" class="sr-only" data-gallery-upload-input @error('images') aria-invalid="true" @enderror>
                </label>
                <ul class="mt-3 grid grid-cols-3 gap-2 empty:hidden sm:grid-cols-5" data-gallery-upload-preview></ul>
                @error('images') <p class="admin-error">{{ $message }}</p> @enderror
                @foreach ($errors->get('images.*') as $messages)
                    <p class="admin-error">{{ $messages[0] }}</p>
                @endforeach
            </div>

            <div>
                <label for="youtube_links" class="admin-label">Video YouTube <span class="font-normal text-iron-500">(opsional)</span></label>
                <textarea id="youtube_links" name="youtube_links" rows="2" maxlength="2000" class="admin-input font-mono text-sm"
                    placeholder="https://www.youtube.com/watch?v=…&#10;https://youtu.be/…" @error('youtube_links') aria-invalid="true" @enderror>{{ old('youtube_links') }}</textarea>
                @error('youtube_links')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Satu link per baris. Video ditaruh setelah foto baru.</p>
                @enderror
            </div>
        </section>

        <section class="card p-5 sm:p-6">
            <label for="caption" class="admin-label">Keterangan</label>
            <textarea id="caption" name="caption" rows="5" maxlength="2200" required data-char-count
                class="admin-input" placeholder="mis. Kastil Lunaris karya NalaBlu, dibangun 3 minggu full survival!" @error('caption') aria-invalid="true" @enderror>{{ old('caption', $post->caption) }}</textarea>
            @error('caption')
                <p class="admin-error">{{ $message }}</p>
            @else
                <p class="admin-hint"><span data-char-counter>0</span>/2200 karakter.</p>
            @enderror
        </section>
    </div>

    <div class="space-y-6">
        {{-- Publikasi --}}
        <section class="card space-y-5 p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Publikasi</h2>

            <fieldset class="grid grid-cols-2 gap-2">
                <legend class="sr-only">Status</legend>
                @foreach (['publish' => ['Terbitkan', 'Tampil sesuai waktu terbit'], 'draft' => ['Draft', 'Simpan tanpa tampil']] as $value => [$label, $hint])
                    <label class="cursor-pointer rounded-xl border-2 border-white/10 bg-ink-950/50 p-3 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                        <input type="radio" name="status" value="{{ $value }}" class="sr-only" data-publish-status @checked($selectedStatus === $value)>
                        <span class="block text-sm font-bold text-white">{{ $label }}</span>
                        <span class="block text-xs text-iron-400">{{ $hint }}</span>
                    </label>
                @endforeach
            </fieldset>

            <div data-publish-date @if ($selectedStatus === 'draft') hidden @endif>
                <label for="published_at" class="admin-label">Waktu terbit (WIB)</label>
                <input id="published_at" name="published_at" type="datetime-local" value="{{ $publishedAtValue }}"
                    class="admin-input scheme-dark" @error('published_at') aria-invalid="true" @enderror>
                @error('published_at')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Isi waktu nanti untuk menjadwalkan. Postingan terbit &lt; {{ GalleryPost::NEW_BADGE_DAYS }} hari mendapat label Baru.</p>
                @enderror
            </div>

            <div>
                <div class="flex items-end justify-between gap-2">
                    <label for="gallery_album_id" class="admin-label">Album</label>
                    <a href="{{ route('admin.gallery-albums.index') }}" class="text-xs font-semibold text-gold-300 hover:text-gold-200">Kelola album</a>
                </div>
                <select id="gallery_album_id" name="gallery_album_id" class="admin-input" @error('gallery_album_id') aria-invalid="true" @enderror>
                    <option value="">Tanpa album</option>
                    @foreach ($albums as $album)
                        <option value="{{ $album->id }}" @selected((string) old('gallery_album_id', $post->gallery_album_id) === (string) $album->id)>{{ $album->name }}</option>
                    @endforeach
                </select>
                @error('gallery_album_id') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="builder_name" class="admin-label">Build oleh <span class="font-normal text-iron-500">(opsional)</span></label>
                <div class="mt-2 flex items-center gap-3">
                    <img src="https://mc-heads.net/avatar/{{ old('builder_name', $post->builder_name) ?: 'MHF_Question' }}/64" alt="" width="40" height="40"
                        class="size-10 shrink-0 rounded-md bg-ink-700 [image-rendering:pixelated]" data-nickname-preview>
                    <input id="builder_name" name="builder_name" type="text" value="{{ old('builder_name', $post->builder_name) }}" maxlength="16"
                        class="admin-input mt-0 font-mono" placeholder="Nickname pemain" data-nickname-input @error('builder_name') aria-invalid="true" @enderror>
                </div>
                @error('builder_name')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Untuk build pemain, tampil sebagai "Build oleh …".</p>
                @enderror
            </div>

            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Pin di atas</span>
                    <span class="block text-xs text-iron-400">Selalu tampil paling kiri atas.</span>
                </span>
                <input type="checkbox" name="is_pinned" value="1" class="peer sr-only" @checked(old('is_pinned', $post->is_pinned))>
                <span class="{{ $toggleClass }}"></span>
            </label>
        </section>

        {{-- Komentar --}}
        <section class="card space-y-4 p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Komentar</h2>
            <fieldset class="grid gap-2">
                <legend class="sr-only">Komentar</legend>
                @foreach ($commentModes as $value => [$label, $hint])
                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border-2 border-white/10 bg-ink-950/50 px-3 py-2.5 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                        <input type="radio" name="comments_mode" value="{{ $value }}" class="sr-only" data-comments-mode @checked($selectedCommentsMode === $value)>
                        <span class="text-sm font-bold text-white">{{ $label }}</span>
                        <span class="text-xs text-iron-400">{{ $hint }}</span>
                    </label>
                @endforeach
            </fieldset>

            <div data-comments-close-date @if ($selectedCommentsMode !== 'until') hidden @endif>
                <label for="comments_close_at" class="admin-label">Komentar dibuka sampai (WIB)</label>
                <input id="comments_close_at" name="comments_close_at" type="datetime-local" value="{{ $commentsCloseAtValue }}"
                    class="admin-input scheme-dark" @error('comments_close_at') aria-invalid="true" @enderror>
                @error('comments_close_at')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Lewat dari waktu ini komentar otomatis ditutup. Bisa dibuka lagi kapan saja.</p>
                @enderror
            </div>
        </section>

        <div class="flex gap-3">
            <a href="{{ route('admin.gallery.index') }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
            <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
                <x-icon name="check" /> {{ $submitLabel }}
            </button>
        </div>
    </div>
</form>
