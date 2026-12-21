{{--
    Form tambah/ubah produk. Kolom "Detail" berganti mengikuti tipe tampilan kategori terpilih.
    @var \App\Models\Product $product
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\ProductCategory> $categories
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
    @var list<array{value: string, label: string, group: string, price: int, is_rank: bool, is_hidden: bool}> $bundleItemChoices
--}}
@php
    use App\DiscountType;
    use App\Models\Product;
    use App\ProductDisplayType;

    $selectedDiscountType = (string) old('discount_type', $product->discount_type?->value ?? '');
    $previewPrice = (int) old('price', $product->price);
    $previewDiscount = DiscountType::tryFrom($selectedDiscountType)?->discountAmount($previewPrice, (int) old('discount_value', $product->discount_value)) ?? 0;
    $previewFinalPrice = $previewPrice - $previewDiscount;
    $previewHasDiscount = $previewDiscount > 0;

    $selectedCategoryId = (int) old('product_category_id', $product->product_category_id);
    $selectedType = $categories->firstWhere('id', $selectedCategoryId)?->display_type ?? $categories->first()?->display_type;
    /** Paket selalu satu harga, walau kategorinya diberi pilihan durasi. */
    $hasDurationPricing = fn (\App\Models\ProductCategory $category): bool => $category->display_type !== ProductDisplayType::Bundle && $category->hasDurationOptions();
    $currentCategory = $categories->firstWhere('id', $selectedCategoryId) ?? $categories->first();
    $usesDurations = $currentCategory !== null && $hasDurationPricing($currentCategory);
    $isBundle = $selectedType === ProductDisplayType::Bundle;
    $dateTimeValue = fn (string $key): ?string => old($key, $product->{$key}?->format('Y-m-d\TH:i'));
    $attribute = fn (string $key, mixed $default = null): mixed => old("type_attributes.{$key}", $product->type_attributes[$key] ?? $default);
    $lines = fn (mixed $value): string => implode("\n", (array) $value);
    $typeTitles = [
        'rank' => ['Detail rank', 'Tingkat menentukan urutan upgrade: pemain rank rendah cukup bayar selisih harga.'],
        'currency' => ['Detail Balance', 'Jumlah Balance in-game yang diterima pemain.'],
        'item' => ['Detail item', 'Info item yang tampil di kartu dan halaman detail produk.'],
        'cosmetic' => ['Detail tag', 'Preview tag di kartu produk store.'],
        'bundle' => ['Detail paket', 'Beberapa produk otomatis yang dijual sekaligus dengan satu harga.'],
    ];
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-[1fr_22rem]" novalidate data-product-form>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="min-w-0 space-y-6">
        {{-- Info dasar --}}
        <section class="card space-y-5 p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Info produk</h2>

            <div>
                <label for="product_category_id" class="admin-label">Kategori</label>
                <select id="product_category_id" name="product_category_id" class="admin-input" data-product-category
                    @error('product_category_id') aria-invalid="true" @enderror>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" data-display-type="{{ $category->display_type->value }}" data-duration-options="{{ $hasDurationPricing($category) ? '1' : '' }}" @selected($selectedCategoryId === $category->id)>
                            {{ $category->name }} — {{ $category->display_type->label() }}{{ $category->is_active ? '' : ' (disembunyikan)' }}
                        </option>
                    @endforeach
                </select>
                @error('product_category_id') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="name" class="admin-label">Nama produk</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $product->name) }}" maxlength="60" required
                        class="admin-input" placeholder="mis. Lunaris" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <p class="admin-label">Alamat halaman</p>
                    <p class="mt-1.5 truncate rounded-lg bg-white/3 px-3.5 py-2.5 font-mono text-sm text-iron-300" title="{{ $product->exists ? $product->storeUrl() : '' }}">
                        @if ($product->exists)
                            …/{{ $product->category?->slug }}/<span class="text-white">{{ $product->slug }}</span>
                        @else
                            <span class="text-iron-500">dibuat otomatis dari nama</span>
                        @endif
                    </p>
                    <p class="admin-hint">Otomatis dari nama produk. Nama yang sama di satu kategori diberi akhiran -2, -3, dst.</p>
                </div>
            </div>

            <div>
                <label for="short_description" class="admin-label">Deskripsi singkat <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                <input id="short_description" name="short_description" type="text" value="{{ old('short_description', $product->short_description) }}" maxlength="160"
                    class="admin-input" placeholder="Satu kalimat di bawah nama produk." @error('short_description') aria-invalid="true" @enderror>
                @error('short_description') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="badge" class="admin-label">Badge <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                <input id="badge" name="badge" type="text" value="{{ old('badge', $product->badge) }}" maxlength="30" list="badge-suggestions"
                    class="admin-input sm:max-w-xs" placeholder="mis. Terlaris" @error('badge') aria-invalid="true" @enderror>
                <datalist id="badge-suggestions">
                    @foreach (Product::BADGE_SUGGESTIONS as $suggestion)
                        <option value="{{ $suggestion }}"></option>
                    @endforeach
                </datalist>
                @error('badge')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Label kecil di pojok kartu produk.</p>
                @enderror
            </div>
        </section>

        {{-- Detail khusus tipe: hanya fieldset tipe terpilih yang aktif & terkirim --}}
        @foreach ($typeTitles as $typeValue => [$typeTitle, $typeHint])
            @php $isCurrentType = $selectedType?->value === $typeValue; @endphp
            <fieldset class="card space-y-5 p-5 sm:p-6" data-type-fields="{{ $typeValue }}" @if (! $isCurrentType) hidden disabled @endif>
                <div>
                    <legend class="font-display text-xl text-white">{{ $typeTitle }}</legend>
                    <p class="mt-1 text-sm text-iron-400">{{ $typeHint }}</p>
                </div>

                @switch($typeValue)
                    @case('rank')
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="rank_tier" class="admin-label">Tingkat rank</label>
                                <input id="rank_tier" name="type_attributes[tier]" type="number" min="1" max="99" value="{{ $attribute('tier', 1) }}"
                                    class="admin-input font-mono" @error('type_attributes.tier') aria-invalid="true" @enderror>
                                @error('type_attributes.tier')
                                    <p class="admin-error">{{ $message }}</p>
                                @else
                                    <p class="admin-hint">1 = rank terendah.</p>
                                @enderror
                            </div>
                            @include('admin.products.color-field', ['id' => 'rank_color', 'value' => $attribute('color', '#f8d045')])
                        </div>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="rank_luckperms_group" class="admin-label">Grup LuckPerms</label>
                                <input id="rank_luckperms_group" name="type_attributes[luckperms_group]" type="text" maxlength="64" value="{{ $attribute('luckperms_group') }}"
                                    class="admin-input font-mono" placeholder="mis. crescent" autocomplete="off" spellcheck="false"
                                    @error('type_attributes.luckperms_group') aria-invalid="true" @enderror>
                                @error('type_attributes.luckperms_group')
                                    <p class="admin-error">{{ $message }}</p>
                                @else
                                    <p class="admin-hint">Nama grup di server. Dipakai untuk mengenali rank permanen pemain saat upgrade.</p>
                                @enderror
                            </div>
                            <div>
                                <label for="rank_equivalent_groups" class="admin-label">Grup setara <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                                <textarea id="rank_equivalent_groups" name="type_attributes[equivalent_groups]" rows="2" class="admin-input font-mono" spellcheck="false"
                                    placeholder="satu grup per baris" @error('type_attributes.equivalent_groups*') aria-invalid="true" @enderror>{{ $lines($attribute('equivalent_groups', [])) }}</textarea>
                                @error('type_attributes.equivalent_groups*')
                                    <p class="admin-error">{{ $message }}</p>
                                @else
                                    <p class="admin-hint">Grup lama atau grup lain yang dianggap sama dengan rank ini.</p>
                                @enderror
                            </div>
                        </div>
                        <div class="grid gap-5 sm:grid-cols-2">
                            @include('admin.products.image-upload-field', ['key' => 'icon_path', 'label' => 'Ikon rank', 'hint' => 'PNG persegi, mis. 64×64 px.'])
                            @include('admin.products.image-upload-field', ['key' => 'prefix_path', 'label' => 'Gambar prefix', 'hint' => 'PNG prefix chat, latar transparan.'])
                        </div>
                        @break

                    @case('currency')
                        @php $isCustomBalance = filter_var($attribute('custom_amount'), FILTER_VALIDATE_BOOLEAN); @endphp
                        {{-- Custom balance: pemain mengetik nominal Rupiah; isian jumlah tetap disembunyikan lewat CSS (has-checked). --}}
                        <div class="group/balance space-y-4">
                        <label class="flex cursor-pointer items-start justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                            <span>
                                <span class="block text-sm font-semibold text-white">Custom balance</span>
                                <span class="block text-xs text-iron-400">Pemain mengetik sendiri nominal Rupiah, Balance dihitung dari kurs di bawah.</span>
                            </span>
                            <input type="hidden" name="type_attributes[custom_amount]" value="0">
                            <input type="checkbox" name="type_attributes[custom_amount]" value="1" class="peer sr-only" @checked($isCustomBalance) data-custom-balance-toggle>
                            <span class="relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-gold-400 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                        </label>

                        <div class="hidden gap-4 group-has-checked/balance:grid sm:grid-cols-3">
                            <div>
                                <label for="balance_per_thousand" class="admin-label">Balance per Rp1.000</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-3.5 mt-2 flex items-center font-bold text-iron-400">$</span>
                                    <input id="balance_per_thousand" name="type_attributes[balance_per_thousand]" type="number" min="1" value="{{ $attribute('balance_per_thousand') }}"
                                        class="admin-input pl-7 font-mono" placeholder="2500" @error('type_attributes.balance_per_thousand') aria-invalid="true" @enderror>
                                </div>
                                @error('type_attributes.balance_per_thousand') <p class="admin-error">{{ $message }}</p> @else <p class="admin-hint">Mis. 2500: bayar Rp10.000 dapat $25.000.</p> @enderror
                            </div>
                            <div>
                                <label for="custom_min_price" class="admin-label">Nominal minimal (Rp)</label>
                                <input id="custom_min_price" name="type_attributes[min_price]" type="number" min="{{ \App\Models\Order::MINIMUM_PAYMENT }}" value="{{ $attribute('min_price') }}"
                                    class="admin-input font-mono" placeholder="5000" @error('type_attributes.min_price') aria-invalid="true" @enderror>
                                @error('type_attributes.min_price') <p class="admin-error">{{ $message }}</p> @else <p class="admin-hint">Paling kecil Rp{{ number_format(\App\Models\Order::MINIMUM_PAYMENT, 0, ',', '.') }}.</p> @enderror
                            </div>
                            <div>
                                <label for="custom_max_price" class="admin-label">Nominal maksimal (Rp)</label>
                                <input id="custom_max_price" name="type_attributes[max_price]" type="number" max="{{ \App\Models\Order::MAXIMUM_PAYMENT }}" value="{{ $attribute('max_price') }}"
                                    class="admin-input font-mono" placeholder="500000" @error('type_attributes.max_price') aria-invalid="true" @enderror>
                                @error('type_attributes.max_price') <p class="admin-error">{{ $message }}</p> @else <p class="admin-hint">Paling besar Rp{{ number_format(\App\Models\Order::MAXIMUM_PAYMENT, 0, ',', '.') }}.</p> @enderror
                            </div>
                            <p class="admin-hint sm:col-span-3">Harga & diskon di bagian Harga diabaikan: pemain membayar sesuai nominal yang diketik. Di command, tulis <code class="text-iron-300">{amount}</code> untuk jumlah Balance-nya, mis. <code class="text-iron-300">eco give {player} {amount}</code>.</p>
                        </div>

                        <div class="sm:max-w-xs group-has-checked/balance:hidden">
                            <label for="currency_amount" class="admin-label">Jumlah Balance</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3.5 mt-2 flex items-center font-bold text-iron-400">$</span>
                                <input id="currency_amount" name="type_attributes[amount]" type="number" min="1" value="{{ $attribute('amount') }}"
                                    class="admin-input pl-7 font-mono" placeholder="25000" @error('type_attributes.amount') aria-invalid="true" @enderror>
                            </div>
                            @error('type_attributes.amount')
                                <p class="admin-error">{{ $message }}</p>
                            @else
                                <p class="admin-hint">Bisa dipakai di command sebagai <code class="text-iron-300">{amount}</code>.</p>
                            @enderror
                        </div>
                        </div>
                        @break

                    @case('item')
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="item_rarity" class="admin-label">Kelangkaan</label>
                                <select id="item_rarity" name="type_attributes[rarity]" class="admin-input" @error('type_attributes.rarity') aria-invalid="true" @enderror>
                                    @foreach (Product::RARITIES as $rarity)
                                        <option value="{{ $rarity }}" @selected($attribute('rarity', 'Rare') === $rarity)>{{ $rarity }}</option>
                                    @endforeach
                                </select>
                                @error('type_attributes.rarity') <p class="admin-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div>
                            <label for="item_enchantments" class="admin-label">Enchant <span class="font-normal normal-case tracking-normal text-iron-500">(satu per baris, opsional)</span></label>
                            <textarea id="item_enchantments" name="type_attributes[enchantments]" rows="3" class="admin-input font-mono"
                                placeholder="Lure III&#10;Unbreaking III" @error('type_attributes.enchantments*') aria-invalid="true" @enderror>{{ $lines($attribute('enchantments', [])) }}</textarea>
                            @error('type_attributes.enchantments*') <p class="admin-error">{{ $message }}</p> @enderror
                        </div>
                        @break

                    @case('cosmetic')
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="cosmetic_tag_text" class="admin-label">Teks tag</label>
                                <input id="cosmetic_tag_text" name="type_attributes[tag_text]" type="text" maxlength="30" value="{{ $attribute('tag_text') }}"
                                    class="admin-input font-mono" placeholder="[Legend]" data-tag-preview-text @error('type_attributes.tag_text') aria-invalid="true" @enderror>
                                @error('type_attributes.tag_text') <p class="admin-error">{{ $message }}</p> @enderror
                            </div>
                            @include('admin.products.color-field', ['id' => 'cosmetic_color', 'value' => $attribute('color', '#c77be6')])
                        </div>
                        <div class="rounded-lg bg-ink-950 px-4 py-3 font-mono text-sm">
                            <span class="text-iron-500">Preview chat:</span>
                            <span class="text-white">Steve</span>
                            <span class="font-bold" data-tag-preview style="color: {{ $attribute('color', '#c77be6') }}">{{ $attribute('tag_text') ?: '[Tag]' }}</span><span class="text-iron-400">: halo semua!</span>
                        </div>
                        <p class="admin-hint">Tag selalu tampil setelah nickname.</p>
                        @break

                    @case('bundle')
                        @include('admin.products.bundle-fields', ['attribute' => $attribute, 'bundleItemChoices' => $bundleItemChoices])
                        @break
                @endswitch
            </fieldset>
        @endforeach

        @include('admin.products.images-section')

        {{-- Benefit --}}
        <section class="card p-5 sm:p-6">
            <label for="benefits" class="font-display text-xl text-white">Benefit</label>
            <p class="mt-1 text-sm text-iron-400">Satu benefit per baris. Tampil sebagai daftar centang di halaman detail produk.</p>
            <div class="mt-2 flex gap-1" data-format-toolbar="benefits">
                <button type="button" data-format-wrap="**" data-format-placeholder="teks tebal" title="Tebal (Ctrl+B)" aria-label="Tebal"
                    class="grid size-8 place-items-center rounded-md bg-white/5 text-sm font-black text-iron-200 hover:bg-white/10 hover:text-white">B</button>
                <button type="button" data-format-wrap="*" data-format-placeholder="teks miring" title="Miring (Ctrl+I)" aria-label="Miring"
                    class="grid size-8 place-items-center rounded-md bg-white/5 font-serif text-sm italic text-iron-200 hover:bg-white/10 hover:text-white">I</button>
                <button type="button" data-format-wrap="~~" data-format-placeholder="teks dicoret" title="Coret" aria-label="Coret"
                    class="grid size-8 place-items-center rounded-md bg-white/5 text-sm text-iron-200 line-through hover:bg-white/10 hover:text-white">S</button>
            </div>
            <textarea id="benefits" name="benefits" rows="6" class="admin-input mt-1.5" placeholder="Prefix [LUNARIS] di chat & tab&#10;**6** /sethome&#10;/repair setiap 1 jam"
                @error('benefits*') aria-invalid="true" @enderror>{{ $lines(old('benefits', $product->benefits ?? [])) }}</textarea>
            @error('benefits*')
                <p class="admin-error">{{ $message }}</p>
            @else
                <p class="admin-hint">Pilih teks lalu klik tombol di atas. Hasilnya: <strong class="text-iron-200">**tebal**</strong>, <em>*miring*</em>, <span class="line-through">~~coret~~</span>.</p>
            @enderror
        </section>

        {{-- Pengiriman: otomatis (command) atau custom (isian + kode WhatsApp) --}}
        @include('admin.products.fulfillment-section', ['lines' => $lines, 'usesDurations' => $usesDurations, 'isBundle' => $isBundle])

        {{-- Harga & command per durasi (kategori berpilihan durasi). Satu panel per kategori, yang tampil mengikuti kategori terpilih. --}}
        @foreach ($categories->filter($hasDurationPricing) as $durationCategory)
            @include('admin.products.duration-prices', [
                'durationCategory' => $durationCategory,
                'isSelected' => $durationCategory->id === ($selectedCategoryId ?: $categories->first()?->id),
                'lines' => $lines,
            ])
        @endforeach

        {{-- Proyeksi harga upgrade rank: dihitung server dari isian form yang belum disimpan (resources/js/app.js). --}}
        <section class="card p-5 sm:p-6" aria-labelledby="upgrade-preview-heading" hidden
            data-upgrade-preview="{{ route('admin.products.upgrade-preview') }}" data-product-id="{{ $product->id }}">
            <h2 id="upgrade-preview-heading" class="font-display text-xl text-white">Proyeksi harga upgrade</h2>
            <p class="mt-1 text-sm text-iron-400">Yang akan dibayar pemain kalau isian di form ini disimpan. Hanya untuk rank permanen.</p>
            <div class="mt-4" data-upgrade-preview-body aria-live="polite"></div>
        </section>
    </div>

    <div class="space-y-6">
        {{-- Harga --}}
        <fieldset class="min-w-0" data-pricing-single @if ($usesDurations) hidden disabled @endif>
        <section class="card space-y-5 p-5 sm:p-6 [form:has([data-custom-balance-toggle]:checked:enabled)_&]:hidden" data-discount>
            <h2 class="font-display text-xl text-white">Harga</h2>

            <div>
                <label for="price" class="admin-label">Harga normal (Rp)</label>
                <input id="price" name="price" type="number" min="{{ \App\Models\Order::MINIMUM_PAYMENT }}" max="{{ \App\Models\Order::MAXIMUM_PAYMENT }}" step="1" value="{{ old('price', $product->price) }}" required
                    class="admin-input font-mono" placeholder="150000" data-discount-price @error('price') aria-invalid="true" @enderror>
                @error('price')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Tulis angka saja tanpa titik, mis. 150000 untuk Rp150.000. Batas QRIS Rp1.000–Rp10.000.000.</p>
                @enderror
            </div>

            <fieldset>
                <legend class="admin-label">Diskon</legend>
                <div class="mt-2 grid grid-cols-3 gap-1 rounded-lg bg-ink-950 p-1 ring-1 ring-white/10">
                    @foreach (['' => 'Tanpa', DiscountType::Fixed->value => 'Rupiah', DiscountType::Percent->value => 'Persen'] as $typeValue => $typeLabel)
                        <label class="cursor-pointer rounded-md px-2 py-2 text-center text-sm font-semibold text-iron-400 transition hover:text-white has-checked:bg-gold-400 has-checked:text-ink-950 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                            <input type="radio" name="discount_type" value="{{ $typeValue }}" class="sr-only" data-discount-type
                                @checked($selectedDiscountType === $typeValue)>
                            {{ $typeLabel }}
                        </label>
                    @endforeach
                </div>
                @error('discount_type') <p class="admin-error">{{ $message }}</p> @enderror

                <div class="mt-3" data-discount-value-field @if ($selectedDiscountType === '') hidden @endif>
                    <label for="discount_value" class="sr-only">Nilai diskon</label>
                    <div class="relative">
                        <input id="discount_value" name="discount_value" type="number" min="1" value="{{ old('discount_value', $product->discount_value) }}"
                            class="admin-input mt-0 pr-16 font-mono" placeholder="mis. 25" data-discount-value @error('discount_value') aria-invalid="true" @enderror>
                        <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-sm font-semibold text-iron-400" data-discount-unit>
                            {{ $selectedDiscountType === DiscountType::Percent->value ? '%' : 'Rp' }}
                        </span>
                    </div>
                    @error('discount_value') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            <div class="flex items-center justify-between gap-3 rounded-lg bg-gold-400/10 px-4 py-3">
                <span class="text-xs font-bold uppercase tracking-wider text-gold-200">Harga bayar</span>
                <span class="text-right">
                    <span class="block text-xs text-red-400 line-through" data-discount-original @unless ($previewHasDiscount) hidden @endunless>{{ \App\Rupiah::format((int) $previewPrice) }}</span>
                    <span class="font-mono text-lg font-bold text-white" data-discount-final>{{ \App\Rupiah::format((int) $previewFinalPrice) }}</span>
                </span>
            </div>

            <div>
                <label for="duration_days" class="admin-label">Durasi (hari) <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                <input id="duration_days" name="duration_days" type="number" min="1" value="{{ old('duration_days', $product->duration_days) }}"
                    class="admin-input font-mono" placeholder="Permanen" @error('duration_days') aria-invalid="true" @enderror>
                @error('duration_days')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Kosongkan untuk produk permanen.</p>
                @enderror
            </div>
        </section>
        </fieldset>

        {{-- Jadwal jual & batas beli --}}
        <section class="card space-y-5 p-5 sm:p-6">
            <div>
                <h2 class="font-display text-xl text-white">Jadwal &amp; batas beli</h2>
                <p class="mt-1 text-sm text-iron-400">Opsional. Cocok untuk paket event atau promo terbatas.</p>
            </div>

            <div>
                <label for="available_from" class="admin-label">Mulai dijual</label>
                <input id="available_from" name="available_from" type="datetime-local" value="{{ $dateTimeValue('available_from') }}"
                    class="admin-input font-mono" @error('available_from') aria-invalid="true" @enderror>
                @error('available_from') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="available_until" class="admin-label">Berhenti dijual</label>
                <input id="available_until" name="available_until" type="datetime-local" value="{{ $dateTimeValue('available_until') }}"
                    class="admin-input font-mono" @error('available_until') aria-invalid="true" @enderror>
                @error('available_until')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Kosongkan keduanya untuk dijual terus. Di luar jadwal, produk tidak tampil di store.</p>
                @enderror
            </div>

            <div>
                <label for="purchase_limit" class="admin-label">Batas beli per pemain</label>
                <input id="purchase_limit" name="purchase_limit" type="number" min="1" max="1000" value="{{ old('purchase_limit', $product->purchase_limit) }}"
                    class="admin-input font-mono" placeholder="Tanpa batas" @error('purchase_limit') aria-invalid="true" @enderror>
                @error('purchase_limit')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Dihitung dari pesanan yang tidak ditolak selama jadwal jual.</p>
                @enderror
            </div>
        </section>

        {{-- Tampilan di store --}}
        <section class="card space-y-5 p-5 sm:p-6">
            <h2 class="font-display text-xl text-white">Tampil di store</h2>

            <div>
                <label for="sort_order" class="admin-label">Urutan</label>
                <input id="sort_order" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $product->sort_order) }}" required
                    class="admin-input font-mono" @error('sort_order') aria-invalid="true" @enderror>
                @error('sort_order')
                    <p class="admin-error">{{ $message }}</p>
                @else
                    <p class="admin-hint">Urutan di dalam kategori. Angka kecil tampil lebih dulu.</p>
                @enderror
            </div>

            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Tampilkan di store</span>
                    <span class="block text-xs text-iron-400">Matikan untuk menyembunyikan sementara.</span>
                </span>
                <input type="checkbox" name="is_active" value="1" class="peer sr-only" @checked(old('is_active', $product->is_active))>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>

            <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                <span>
                    <span class="block text-sm font-semibold text-white">Produk unggulan</span>
                    <span class="block text-xs text-iron-400">Tampil di section Produk Unggulan Beranda (maks. {{ \App\Http\Controllers\HomeController::FEATURED_PRODUCT_LIMIT }}, ikut urutan kategori lalu produk).</span>
                </span>
                <input type="checkbox" name="is_featured" value="1" class="peer sr-only" @checked(old('is_featured', $product->is_featured))>
                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
            </label>
        </section>

        <div class="flex gap-3">
            <a href="{{ route('admin.products.index', array_filter(['kategori' => $product->product_category_id])) }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
            <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
                <x-icon name="check" /> {{ $submitLabel }}
            </button>
        </div>
    </div>
</form>
