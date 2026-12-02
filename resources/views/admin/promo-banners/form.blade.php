{{--
    Form tambah/ubah banner promo, dengan preview langsung (JS: [data-banner-form] di app.js).
    @var \App\Models\PromoBanner $banner
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
--}}
@php
    use App\BannerTone;
    use App\Models\PromoBanner;

    $selectedTone = old('tone', $banner->tone?->value);
    $selectedBadgeTone = old('badge_tone', $banner->badge_tone?->value);
    $selectedBadgeIcon = old('badge_icon', $banner->badge_icon);
    $currentImageUrl = $banner->imageUrl();

    /** Banner untuk preview: nilai lama form (setelah gagal validasi) diutamakan. */
    $previewBanner = (clone $banner)->fill([
        'badge_text' => old('badge_text', $banner->badge_text),
        'badge_icon' => $selectedBadgeIcon,
        'badge_tone' => BannerTone::tryFrom((string) $selectedBadgeTone) ?? BannerTone::Red,
        'title' => old('title', $banner->title) ?: 'Judul banner',
        'highlight' => old('highlight', $banner->highlight),
        'description' => old('description', $banner->description),
        'cta_label' => old('cta_label', $banner->cta_label),
        'cta_url' => old('cta_url', $banner->cta_url),
        'tone' => BannerTone::tryFrom((string) $selectedTone) ?? BannerTone::Gold,
    ]);

    $toInputDate = fn ($value): ?string => $value?->format('Y-m-d\TH:i');
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="space-y-6" novalidate data-banner-form>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    {{-- Preview --}}
    <section class="card p-4 sm:p-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 font-display text-xl text-white"><x-icon name="eye" class="size-5 text-gold-300" /> Preview</h2>
            <p class="text-xs text-iron-400">Berubah langsung saat kamu mengetik. Di layar HP, gambar tidak ditampilkan.</p>
        </div>
        <div class="overflow-hidden rounded-2xl border border-white/10">
            <x-promo-banner :banner="$previewBanner" preview />
        </div>
    </section>

    <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
        <div class="space-y-6">
            {{-- Teks --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <h2 class="font-display text-xl text-white">Teks</h2>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="title" class="admin-label">Judul</label>
                        <input id="title" name="title" type="text" value="{{ old('title', $banner->title) }}" maxlength="60" required
                            class="admin-input" placeholder="mis. Season 3 Sale" data-banner-input="title" data-banner-fallback="Judul banner"
                            @error('title') aria-invalid="true" @enderror>
                        @error('title') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="highlight" class="admin-label">Teks sorotan <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                        <input id="highlight" name="highlight" type="text" value="{{ old('highlight', $banner->highlight) }}" maxlength="60"
                            class="admin-input" placeholder="mis. Diskon 25% Semua Rank" data-banner-input="highlight"
                            @error('highlight') aria-invalid="true" @enderror>
                        @error('highlight')
                            <p class="admin-error">{{ $message }}</p>
                        @else
                            <p class="admin-hint">Baris kedua judul, berwarna sesuai tema.</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="description" class="admin-label">Deskripsi <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                    <textarea id="description" name="description" rows="2" maxlength="200" class="admin-input"
                        placeholder="mis. Rayakan dibukanya Season 3 — semua rank lagi diskon." data-banner-input="description"
                        @error('description') aria-invalid="true" @enderror>{{ old('description', $banner->description) }}</textarea>
                    @error('description') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            </section>

            {{-- Badge --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Badge</h2>
                    <p class="mt-1 text-sm text-iron-400">Label kecil di atas judul. Kosongkan teksnya untuk menyembunyikan badge.</p>
                </div>

                <div>
                    <label for="badge_text" class="admin-label">Teks badge <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                    <input id="badge_text" name="badge_text" type="text" value="{{ old('badge_text', $banner->badge_text) }}" maxlength="40"
                        class="admin-input" placeholder="mis. Promo terbatas · s/d 7 Des" data-banner-input="badge_text"
                        @error('badge_text') aria-invalid="true" @enderror>
                    @error('badge_text') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <span class="admin-label">Ikon</span>
                    <div class="mt-2 grid grid-cols-6 gap-2 sm:grid-cols-11">
                        <label class="grid aspect-square cursor-pointer place-items-center rounded-lg border-2 border-white/10 bg-ink-950/50 text-xs font-semibold text-iron-400 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-checked:text-gold-300 has-focus-visible:ring-2 has-focus-visible:ring-gold-300" title="Tanpa ikon">
                            <input type="radio" name="badge_icon" value="" class="sr-only" data-banner-badge-icon-input @checked(blank($selectedBadgeIcon))>
                            <x-icon name="x" class="size-4" />
                            <span class="sr-only">Tanpa ikon</span>
                        </label>
                        @foreach (PromoBanner::BADGE_ICONS as $iconName => $iconLabel)
                            <label class="grid aspect-square cursor-pointer place-items-center rounded-lg border-2 border-white/10 bg-ink-950/50 text-iron-300 transition hover:border-white/25 hover:text-white has-checked:border-gold-400 has-checked:bg-gold-400/10 has-checked:text-gold-300 has-focus-visible:ring-2 has-focus-visible:ring-gold-300" title="{{ $iconLabel }}">
                                <input type="radio" name="badge_icon" value="{{ $iconName }}" class="sr-only" data-banner-badge-icon-input @checked($selectedBadgeIcon === $iconName)>
                                <x-icon :name="$iconName" class="size-5" />
                                <span class="sr-only">{{ $iconLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('badge_icon') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                @include('admin.promo-banners.tone-picker', ['name' => 'badge_tone', 'label' => 'Warna badge', 'selected' => $selectedBadgeTone, 'target' => 'badge'])
            </section>

            {{-- Tombol --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Tombol (CTA)</h2>
                    <p class="mt-1 text-sm text-iron-400">Kosongkan keduanya kalau banner tidak perlu tombol.</p>
                </div>

                <div class="grid gap-5 sm:grid-cols-[14rem_1fr]">
                    <div>
                        <label for="cta_label" class="admin-label">Teks tombol</label>
                        <input id="cta_label" name="cta_label" type="text" value="{{ old('cta_label', $banner->cta_label) }}" maxlength="30"
                            class="admin-input" placeholder="mis. Belanja sekarang" data-banner-input="cta_label"
                            @error('cta_label') aria-invalid="true" @enderror>
                        @error('cta_label') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="cta_url" class="admin-label">Link tujuan</label>
                        <input id="cta_url" name="cta_url" type="text" inputmode="url" value="{{ old('cta_url', $banner->cta_url) }}" maxlength="255"
                            class="admin-input font-mono" placeholder="/{{ $adminServer->slug }}/store/rank" data-banner-input="cta_url"
                            @error('cta_url') aria-invalid="true" @enderror>
                        @error('cta_url')
                            <p class="admin-error">{{ $message }}</p>
                        @else
                            <p class="admin-hint">
                                Halaman di website ini: <code class="text-iron-300">/{{ $adminServer->slug }}/store</code> ·
                                bagian beranda: <code class="text-iron-300">#rank</code> ·
                                situs lain (dibuka di tab baru): <code class="text-iron-300">https://discord.gg/…</code>
                            </p>
                        @enderror
                    </div>
                </div>
            </section>

            {{-- Gambar --}}
            <section class="card p-5 sm:p-6" data-banner-image-upload data-recommended-ratio="2">
                <h2 class="font-display text-xl text-white">Gambar kanan <span class="text-sm font-normal text-iron-500">(opsional)</span></h2>
                <p class="mt-1 text-sm text-iron-400">
                    Rasio <strong class="text-gold-300">{{ PromoBanner::IMAGE_RATIO }}</strong> (lebar 2× tinggi), disarankan
                    <strong class="text-gold-300">{{ PromoBanner::IMAGE_RECOMMENDED_SIZE }}</strong>, PNG dengan latar transparan, maks 2 MB.
                    Gambar dengan rasio lain tetap utuh (tidak dipotong), tapi akan tampil lebih kecil.
                </p>

                <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center">
                    <div class="relative grid aspect-2/1 w-full shrink-0 place-items-center overflow-hidden rounded-lg border border-dashed border-gold-400/40 bg-ink-950 bg-[repeating-conic-gradient(rgb(255_255_255/0.04)_0_25%,transparent_0_50%)] bg-size-[16px_16px] sm:w-64">
                        <img src="{{ $currentImageUrl }}" alt="" data-banner-upload-preview @class(['size-full object-contain', 'hidden' => ! $currentImageUrl])>
                        <span data-banner-upload-placeholder @class(['grid place-items-center gap-1 text-center text-xs text-iron-500', 'hidden' => $currentImageUrl])>
                            <x-icon name="image" class="size-6" />
                            {{ PromoBanner::IMAGE_RATIO }}
                        </span>
                        <span class="pointer-events-none absolute top-1.5 right-1.5 rounded bg-ink-950/80 px-1.5 font-mono text-[10px] text-gold-300">{{ PromoBanner::IMAGE_RATIO }}</span>
                    </div>

                    <div class="min-w-0 flex-1 space-y-2">
                        <label for="image" class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                            <x-icon name="image" /> {{ $currentImageUrl ? 'Ganti gambar' : 'Pilih gambar' }}
                            <input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only"
                                data-banner-image-input @error('image') aria-invalid="true" @enderror>
                        </label>
                        <p class="text-xs text-iron-400" data-banner-image-info>
                            {{ $currentImageUrl ? 'Gambar saat ini. Pilih file baru untuk mengganti.' : 'Belum ada gambar — teks akan memenuhi banner.' }}
                        </p>
                        @if ($currentImageUrl)
                            <label class="flex cursor-pointer items-center gap-2 text-xs text-red-300">
                                <input type="checkbox" name="remove_image" value="1" class="size-4 rounded border-white/20 bg-ink-950 accent-red-500" data-banner-image-remove>
                                Hapus gambar ini
                            </label>
                        @endif
                    </div>
                </div>
                @error('image') <p class="admin-error">{{ $message }}</p> @enderror
            </section>
        </div>

        <div class="space-y-6">
            {{-- Tema --}}
            <section class="card p-5 sm:p-6">
                <h2 class="font-display text-xl text-white">Tema warna</h2>
                <p class="mt-1 mb-4 text-sm text-iron-400">Warna latar, glow, teks sorotan, dan tombol.</p>
                @include('admin.promo-banners.tone-picker', ['name' => 'tone', 'label' => 'Tema', 'selected' => $selectedTone, 'target' => 'banner'])
            </section>

            {{-- Jadwal --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Jadwal tayang</h2>
                    <p class="mt-1 text-sm text-iron-400">Opsional (WIB). Kosongkan untuk tayang terus.</p>
                </div>

                <div>
                    <label for="starts_at" class="admin-label">Mulai</label>
                    <input id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at', $toInputDate($banner->starts_at)) }}"
                        class="admin-input scheme-dark" @error('starts_at') aria-invalid="true" @enderror>
                    @error('starts_at') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="ends_at" class="admin-label">Selesai</label>
                    <input id="ends_at" name="ends_at" type="datetime-local" value="{{ old('ends_at', $toInputDate($banner->ends_at)) }}"
                        class="admin-input scheme-dark" @error('ends_at') aria-invalid="true" @enderror>
                    @error('ends_at')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Setelah waktu ini banner otomatis hilang dari beranda.</p>
                    @enderror
                </div>
            </section>

            {{-- Tampil --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <h2 class="font-display text-xl text-white">Tampil di beranda</h2>

                <div>
                    <label for="sort_order" class="admin-label">Urutan slide</label>
                    <input id="sort_order" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $banner->sort_order) }}" required
                        class="admin-input font-mono" @error('sort_order') aria-invalid="true" @enderror>
                    @error('sort_order')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Angka kecil tampil lebih dulu.</p>
                    @enderror
                </div>

                <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                    <span>
                        <span class="block text-sm font-semibold text-white">Aktif</span>
                        <span class="block text-xs text-iron-400">Matikan untuk menyembunyikan sementara.</span>
                    </span>
                    <input type="checkbox" name="is_active" value="1" class="peer sr-only" @checked(old('is_active', $banner->is_active))>
                    <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                </label>
            </section>

            <div class="flex gap-3">
                <a href="{{ route('admin.promo-banners.index') }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
                <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
                    <x-icon name="check" /> {{ $submitLabel }}
                </button>
            </div>
        </div>
    </div>
</form>
