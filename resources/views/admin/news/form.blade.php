{{--
    Form tulis/ubah berita. Isi ditulis dalam Markdown lewat editor bertoolbar (JS: [data-markdown-editor] di app.js).
    @var \App\Models\NewsPost $post
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
--}}
@php
    use App\Models\NewsPost;
    use App\NewsTag;

    $selectedTag = old('tag', $post->tag?->value);
    $selectedStatus = old('status', $post->exists && $post->published_at === null ? 'draft' : 'publish');
    $publishedAtValue = old('published_at', ($post->published_at ?? now())->format('Y-m-d\TH:i'));
    $coverUrl = $post->coverUrl();

    $toolbar = [
        ['bold', 'Tebal', '<b>B</b>'],
        ['italic', 'Miring', '<i class="font-serif">I</i>'],
        ['heading', 'Subjudul', '<b>H</b>'],
        ['list', 'Daftar', '•&thinsp;—'],
        ['ordered', 'Daftar bernomor', '1.'],
        ['quote', 'Kutipan', '❝'],
        ['link', 'Link', null],
    ];
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-[1fr_22rem]" novalidate>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="min-w-0 space-y-6">
        <section class="card space-y-5 p-5 sm:p-6">
            <div>
                <label for="title" class="admin-label">Judul</label>
                <input id="title" name="title" type="text" value="{{ old('title', $post->title) }}" maxlength="120" required
                    class="admin-input text-base font-semibold" placeholder="mis. Season 3 Resmi Dimulai!" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="slug" class="admin-label">Slug URL</label>
                <input id="slug" name="slug" type="text" value="{{ old('slug', $post->slug) }}" maxlength="140"
                    class="admin-input font-mono" placeholder="otomatis dari judul" @error('slug') aria-invalid="true" @enderror>
                @error('slug')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Alamat berita (sama di semua server): /evertalemc/berita/<span class="text-iron-300">slug</span>. Kosongkan untuk dibuat otomatis.</p>
                @enderror
            </div>

            {{-- Editor isi --}}
            <div data-markdown-editor data-preview-url="{{ route('admin.news.preview') }}" data-upload-url="{{ route('admin.news.images.store') }}">
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <label for="body" class="admin-label">Isi berita</label>
                    <div class="flex rounded-lg bg-ink-950 p-0.5 text-xs font-semibold" role="tablist">
                        <button type="button" role="tab" aria-selected="true" data-editor-tab="write"
                            class="rounded-md px-3 py-1.5 text-iron-400 aria-selected:bg-white/10 aria-selected:text-white">Tulis</button>
                        <button type="button" role="tab" aria-selected="false" data-editor-tab="preview"
                            class="rounded-md px-3 py-1.5 text-iron-400 aria-selected:bg-white/10 aria-selected:text-white">Preview</button>
                    </div>
                </div>

                <div class="mt-2 overflow-hidden rounded-lg border border-white/10 bg-ink-950 has-aria-invalid:border-red-500/70 focus-within:border-gold-400">
                    <div class="flex flex-wrap gap-0.5 border-b border-white/8 p-1.5" data-editor-toolbar>
                        @foreach ($toolbar as [$action, $label, $symbol])
                            <button type="button" data-md="{{ $action }}" title="{{ $label }}" aria-label="{{ $label }}"
                                class="grid h-8 min-w-8 place-items-center rounded-md px-2 text-sm text-iron-200 hover:bg-white/10 hover:text-white">
                                @if ($symbol) {!! $symbol !!} @else <x-icon name="external" /> @endif
                            </button>
                        @endforeach
                        <label title="Sisipkan gambar" class="grid h-8 min-w-8 cursor-pointer place-items-center rounded-md px-2 text-iron-200 hover:bg-white/10 hover:text-white has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                            <x-icon name="image" />
                            <span class="sr-only">Sisipkan gambar</span>
                            <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only" data-editor-image>
                        </label>
                        <span class="ml-auto self-center px-2 text-xs text-iron-500" data-editor-message></span>
                    </div>

                    <textarea id="body" name="body" rows="16" maxlength="20000" required data-editor-input
                        class="block min-h-80 w-full resize-y bg-transparent px-4 py-3 font-mono text-sm/relaxed text-white placeholder:text-iron-500 focus:outline-none"
                        placeholder="Tulis isi berita di sini. Pilih teks lalu klik tombol di atas untuk menebalkan, memiringkan, dll."
                        @error('body') aria-invalid="true" @enderror>{{ old('body', $post->body) }}</textarea>
                    <div hidden data-editor-preview class="news-content min-h-80 px-4 py-3"></div>
                </div>
                @error('body')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">
                        Format: <code class="text-iron-300">**tebal**</code>, <code class="text-iron-300">*miring*</code>, <code class="text-iron-300">## Subjudul</code>,
                        <code class="text-iron-300">- daftar</code>, <code class="text-iron-300">[teks](https://link)</code>. Gambar diupload lewat tombol gambar (maks 2 MB).
                    </p>
                @enderror
            </div>
        </section>

        {{-- Sampul --}}
        <section class="card p-5 sm:p-6" data-image-upload>
            <h2 class="font-display text-xl text-white">Gambar sampul <span class="text-sm font-normal text-iron-500">(opsional)</span></h2>
            <p class="mt-1 text-sm text-iron-400">
                Rasio <strong class="text-gold-300">{{ NewsPost::COVER_RATIO }}</strong>, disarankan <strong class="text-gold-300">{{ NewsPost::COVER_RECOMMENDED_SIZE }}</strong>, maks 2 MB.
                Gambar akan dipotong mengikuti rasio ini.
            </p>
            <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center">
                <div class="relative grid aspect-video w-full shrink-0 place-items-center overflow-hidden rounded-lg border border-dashed border-gold-400/40 bg-ink-950 sm:w-64">
                    <img src="{{ $coverUrl }}" alt="" data-image-preview @class(['size-full object-cover', 'hidden' => ! $coverUrl])>
                    <x-icon name="image" data-image-placeholder @class(['size-6 text-iron-500', 'hidden' => $coverUrl]) />
                    <span class="pointer-events-none absolute top-1.5 right-1.5 rounded bg-ink-950/80 px-1.5 font-mono text-[10px] text-gold-300">{{ NewsPost::COVER_RATIO }}</span>
                </div>
                <div class="min-w-0 flex-1 space-y-2">
                    <label for="cover" class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                        <x-icon name="image" /> {{ $coverUrl ? 'Ganti gambar' : 'Pilih gambar' }}
                        <input id="cover" name="cover" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only" data-image-input @error('cover') aria-invalid="true" @enderror>
                    </label>
                    <p class="truncate text-xs text-iron-400" data-image-filename>{{ $coverUrl ? 'Sampul saat ini.' : 'Tanpa sampul, kartu berita hanya berisi teks.' }}</p>
                    @if ($coverUrl)
                        <label class="flex cursor-pointer items-center gap-2 text-xs text-red-300">
                            <input type="checkbox" name="remove_cover" value="1" class="size-4 rounded border-white/20 bg-ink-950 accent-red-500" data-image-remove>
                            Hapus sampul
                        </label>
                    @endif
                </div>
            </div>
            @error('cover') <p class="admin-error">{{ $message }}</p> @enderror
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
                    <p class="admin-hint">Isi waktu nanti untuk menjadwalkan berita.</p>
                @enderror
            </div>

            <div>
                <label for="tag" class="admin-label">Label</label>
                <select id="tag" name="tag" class="admin-input" @error('tag') aria-invalid="true" @enderror>
                    @foreach (NewsTag::cases() as $tag)
                        <option value="{{ $tag->value }}" @selected($selectedTag === $tag->value)>{{ $tag->label() }}</option>
                    @endforeach
                </select>
                @error('tag') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="author_name" class="admin-label">Penulis (nickname)</label>
                <div class="mt-2 flex items-center gap-3">
                    <img src="https://mc-heads.net/avatar/{{ old('author_name', $post->author_name) ?: 'MHF_Question' }}/64" alt="" width="40" height="40"
                        class="size-10 shrink-0 rounded-md bg-ink-700 [image-rendering:pixelated]" data-nickname-preview>
                    <input id="author_name" name="author_name" type="text" value="{{ old('author_name', $post->author_name) }}" maxlength="16" required
                        class="admin-input mt-0 font-mono" placeholder="EvertaleAdmin" data-nickname-input @error('author_name') aria-invalid="true" @enderror>
                </div>
                @error('author_name') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
        </section>

        <section class="card space-y-3 p-5 sm:p-6">
            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Pin di atas</span>
                    <span class="block text-xs text-iron-400">Selalu tampil paling atas.</span>
                </span>
                <input type="checkbox" name="is_pinned" value="1" class="peer sr-only" @checked(old('is_pinned', $post->is_pinned))>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>
            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Komentar dibuka</span>
                    <span class="block text-xs text-iron-400">Matikan untuk pengumuman tanpa komentar.</span>
                </span>
                <input type="checkbox" name="comments_enabled" value="1" class="peer sr-only" @checked(old('comments_enabled', $post->comments_enabled))>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>
        </section>

        <div class="flex gap-3">
            <a href="{{ route('admin.news.index') }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
            <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
                <x-icon name="check" /> {{ $submitLabel }}
            </button>
        </div>
    </div>
</form>
