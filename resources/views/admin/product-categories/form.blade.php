{{--
    Form tambah/ubah kategori produk.
    @var \App\Models\ProductCategory $category
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
--}}
@php
    use App\Models\ProductCategory;
    use App\ProductDisplayType;
    use App\UpgradeOwnedPrice;

    $selectedIcon = old('icon', $category->icon);
    $selectedType = old('display_type', $category->display_type?->value);
    $hasProducts = ($category->products_count ?? 0) > 0;
    $savedDurationDays = $category->durationOptionDays();
    $durationDaysList = old('duration_days_list', implode(', ', array_filter($savedDurationDays, fn (?int $days): bool => $days !== null)));
    $hasPermanentOption = (bool) old('has_permanent_option', in_array(null, $savedDurationDays, true));
    $selectedOwnedPrice = old('upgrade_owned_price', ($category->upgrade_owned_price ?? UpgradeOwnedPrice::Normal)->value);
@endphp

<form method="POST" action="{{ $action }}" class="grid gap-6 xl:grid-cols-[1fr_22rem]" novalidate>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="space-y-6">
        {{-- Info dasar --}}
        <section class="card space-y-5 p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Info kategori</h2>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="name" class="admin-label">Nama kategori</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $category->name) }}" maxlength="50" required
                        class="admin-input" placeholder="mis. Rank" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="slug" class="admin-label">Slug URL</label>
                    <input id="slug" name="slug" type="text" value="{{ old('slug', $category->slug) }}" maxlength="60"
                        class="admin-input font-mono" placeholder="otomatis dari nama" @error('slug') aria-invalid="true" @enderror>
                    @error('slug')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Dipakai di alamat store: /{{ $adminServer->slug }}/store/<span class="text-iron-300">slug</span>. Kosongkan untuk dibuat otomatis.</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="description" class="admin-label">Deskripsi <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                <textarea id="description" name="description" rows="3" maxlength="300" class="admin-input"
                    placeholder="Tampil di bawah judul kategori di store." @error('description') aria-invalid="true" @enderror>{{ old('description', $category->description) }}</textarea>
                @error('description') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
        </section>

        {{-- Tipe tampilan --}}
        <section class="card p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Tipe tampilan</h2>
            <p class="mt-1 text-sm text-iron-400">Menentukan kolom khusus saat mengisi produk dan bentuk kartu produk di store.</p>
            @if ($hasProducts)
                <p class="mt-3 flex items-start gap-2 rounded-lg bg-gold-500/10 px-3 py-2 text-xs text-gold-200">
                    <x-icon name="alert" class="mt-0.5 shrink-0" />
                    Kategori ini sudah punya {{ $category->products_count }} produk. Mengganti tipe bisa membuat data khusus produknya tidak terpakai.
                </p>
            @endif

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach (ProductDisplayType::cases() as $type)
                    <label @class([
                        'group relative flex gap-3 rounded-xl border-2 p-4 transition',
                        'cursor-pointer border-white/10 bg-ink-950/50 hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300' => $type->isAvailable(),
                        'cursor-not-allowed border-dashed border-white/10 opacity-50' => ! $type->isAvailable(),
                    ])>
                        <input type="radio" name="display_type" value="{{ $type->value }}" class="sr-only"
                            @checked($selectedType === $type->value) @disabled(! $type->isAvailable())>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2 text-sm font-bold text-white">
                                {{ $type->label() }}
                                @unless ($type->isAvailable())
                                    <span class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-black uppercase text-iron-300">Segera</span>
                                @endunless
                            </span>
                            <span class="mt-0.5 block text-xs text-iron-400">{{ $type->description() }}</span>
                        </span>
                        <x-icon name="check" class="hidden size-5 shrink-0 text-gold-300 group-has-checked:block" />
                    </label>
                @endforeach
            </div>
            @error('display_type') <p class="admin-error">{{ $message }}</p> @enderror
        </section>

        {{-- Pilihan durasi --}}
        <section class="card space-y-4 p-5 sm:p-6">
            <div>
                <h2 class="font-display text-xl text-white">Pilihan durasi</h2>
                <p class="mt-1 text-sm text-iron-400">
                    Untuk produk yang bisa dibeli sementara atau permanen, mis. rank 30 hari, 60 hari, atau permanen.
                    Harga, diskon, dan command tiap durasi diisi di masing-masing produk. Kosongkan kalau tidak dipakai.
                </p>
            </div>

            <div>
                <label for="duration_days_list" class="admin-label">Durasi sementara (hari)</label>
                <input id="duration_days_list" name="duration_days_list" type="text" inputmode="numeric" class="admin-input font-mono"
                    value="{{ $durationDaysList }}" placeholder="mis. 30, 60, 90" @error('duration_options*') aria-invalid="true" @enderror>
                @error('duration_options*')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Pisahkan dengan koma. Maksimal {{ ProductCategory::MAX_DURATION_OPTIONS }} pilihan termasuk Permanen.</p>
                @enderror
            </div>

            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Ada pilihan Permanen</span>
                    <span class="block text-xs text-iron-400">Tampil sebagai pilihan terakhir.</span>
                </span>
                <input type="checkbox" name="has_permanent_option" value="1" class="peer sr-only" @checked($hasPermanentOption)>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>
        </section>

        {{-- Upgrade rank --}}
        <section class="card space-y-4 p-5 sm:p-6">
            <div>
                <h2 class="font-display text-xl text-white">Upgrade rank</h2>
                <p class="mt-1 text-sm text-iron-400">
                    Khusus tipe Rank. Pemain yang sudah punya rank permanen cukup bayar selisih saat membeli rank permanen yang lebih tinggi,
                    dan rank yang sama atau lebih rendah ditutup. Rank pemain dibaca dari grup LuckPerms yang dilaporkan plugin.
                </p>
            </div>

            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Upgrade bayar selisih</span>
                    <span class="block text-xs text-iron-400">Tiap rank wajib punya level dan grup LuckPerms yang berbeda.</span>
                </span>
                <input type="checkbox" name="upgrade_enabled" value="1" class="peer sr-only" @checked(old('upgrade_enabled', $category->upgrade_enabled))>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>
            @error('upgrade_enabled') <p class="admin-error">{{ $message }}</p> @enderror
            @if ($category->exists && $category->products->isNotEmpty())
                <div class="rounded-lg bg-white/3 px-4 py-3 text-xs">
                    <p class="text-iron-400">Grup LuckPerms dan tingkat diisi di halaman ubah tiap rank, bagian Detail rank:</p>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($category->products->sortBy(fn ($rank) => $rank->rankTier()) as $rank)
                            @php
                                $rankGroup = $rank->type_attributes['luckperms_group'] ?? null;
                            @endphp
                            <li>
                                <a href="{{ route('admin.products.edit', $rank) }}" target="_blank" rel="noopener"
                                    class="inline-flex items-center gap-1.5 rounded-md bg-white/5 px-2.5 py-1 font-semibold text-iron-100 transition hover:bg-white/10">
                                    {{ $rank->name }}
                                    <span @class(['font-mono font-normal', 'text-iron-400' => $rankGroup, 'text-red-300' => ! $rankGroup])>{{ $rankGroup ?: 'belum diisi' }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <fieldset>
                <legend class="admin-label">Harga rank lama dihitung dari</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach (UpgradeOwnedPrice::cases() as $ownedPrice)
                        <label class="group flex cursor-pointer gap-3 rounded-xl border-2 border-white/10 bg-ink-950/50 p-3 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                            <input type="radio" name="upgrade_owned_price" value="{{ $ownedPrice->value }}" class="sr-only" @checked($selectedOwnedPrice === $ownedPrice->value)>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-bold text-white">{{ $ownedPrice->label() }}</span>
                                <span class="mt-0.5 block text-xs text-iron-400">{{ $ownedPrice->description() }}</span>
                            </span>
                            <x-icon name="check" class="hidden size-5 shrink-0 text-gold-300 group-has-checked:block" />
                        </label>
                    @endforeach
                </div>
                @error('upgrade_owned_price') <p class="admin-error">{{ $message }}</p> @enderror
            </fieldset>
        </section>
    </div>

    <div class="space-y-6">
        {{-- Ikon --}}
        <section class="card p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Ikon</h2>
            <p class="mt-1 text-sm text-iron-400">Tampil di daftar kategori store.</p>
            <div class="mt-4 grid grid-cols-5 gap-2">
                @foreach (ProductCategory::ICONS as $iconName => $iconLabel)
                    <label class="group grid aspect-square cursor-pointer place-items-center rounded-lg border-2 border-white/10 bg-ink-950/50 text-iron-300 transition hover:border-white/25 hover:text-white has-checked:border-gold-400 has-checked:bg-gold-400/10 has-checked:text-gold-300 has-focus-visible:ring-2 has-focus-visible:ring-gold-300"
                        title="{{ $iconLabel }}">
                        <input type="radio" name="icon" value="{{ $iconName }}" class="sr-only" @checked($selectedIcon === $iconName)>
                        <x-icon :name="$iconName" class="size-5" />
                        <span class="sr-only">{{ $iconLabel }}</span>
                    </label>
                @endforeach
            </div>
            @error('icon') <p class="admin-error">{{ $message }}</p> @enderror
        </section>

        {{-- Tampilan di store --}}
        <section class="card space-y-5 p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Tampil di store</h2>

            <div>
                <label for="sort_order" class="admin-label">Urutan</label>
                <input id="sort_order" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $category->sort_order) }}" required
                    class="admin-input font-mono" @error('sort_order') aria-invalid="true" @enderror>
                @error('sort_order')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Angka kecil tampil lebih dulu.</p>
                @enderror
            </div>

            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Tampilkan di store</span>
                    <span class="block text-xs text-iron-400">Matikan untuk menyembunyikan sementara.</span>
                </span>
                <input type="checkbox" name="is_active" value="1" class="peer sr-only" @checked(old('is_active', $category->is_active))>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>
        </section>

        <div class="flex gap-3">
            <a href="{{ route('admin.product-categories.index') }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
            <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
                <x-icon name="check" /> {{ $submitLabel }}
            </button>
        </div>
    </div>
</form>
