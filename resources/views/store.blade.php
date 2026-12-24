{{--
    Store server (StoreController). Isi store baru tampil setelah pemain memasukkan nickname.
    @var \App\Models\Server $server
    @var array{name: string, edition: string}|null $player
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\ProductCategory> $categories  kategori aktif + products_count
    @var \App\Models\ProductCategory|null $selectedCategory
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Product> $products
    @var \App\RankStanding $standing  rank permanen pemain di kategori ini (upgrade bayar selisih)
    @var \App\PurchaseQuote|null $upgradeExample  contoh hitungan upgrade; null = penjelasan upgrade tidak ditampilkan
    @var array<int, list<\App\PurchaseQuote>> $cardQuotes  harga tiap produk untuk pemain ini
    @var \App\Models\Product|null $playerRank  rank permanen tertinggi pemain (dari laporan plugin)
    @var \App\Models\Player|null $topCustomer  belanja terbanyak bulan ini
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Player> $latestBuyers
--}}
@php
    use App\ProductDisplayType;

    $editions = [
        'java' => ['name' => 'Java', 'label' => 'Java Edition', 'hint' => 'PC / Laptop', 'icon' => 'monitor'],
        'bedrock' => ['name' => 'Bedrock', 'label' => 'Bedrock Edition', 'hint' => 'HP, konsol, Windows', 'icon' => 'phone'],
    ];
    $selectedEdition = old('edition', 'java');

    /** Diskon persen terbesar di kategori ini, untuk label promo di header. */
    $biggestDiscountPercent = (int) $products
        ->flatMap(fn ($product) => $product->purchaseOptions())
        ->map(fn ($option) => $option->discountPercent())
        ->max();
@endphp

<x-layouts.app :title="($player && $selectedCategory ? $selectedCategory->name.' — ' : '').'Store — '.$server->name" active="store">
    {{-- ============ HEADER STORE ============ --}}
    {{-- Banner horizontal: logo di kiri, judul + panel status (online · IP · Discord) di kanan. Video di belakang navbar. --}}
    @php
        $discordUrl = \App\Models\Setting::get(\App\Models\Setting::SOCIAL_DISCORD_URL);
        $discordLabel = \App\Models\Setting::get(\App\Models\Setting::SOCIAL_DISCORD_LABEL) ?: 'Discord';
        $discordCounts = $discordUrl ? app(\App\Services\DiscordInvite::class)->counts() : null;
    @endphp
    <section class="relative">
        <div class="absolute inset-x-0 -top-18 bottom-0 -z-10 overflow-hidden">
            <x-background-video effects="scale-105 blur-[3px]" :server="$server" />
            <div class="absolute inset-0 bg-ink-950/65"></div>
            <div class="absolute inset-0 bg-linear-to-r from-ink-950/90 via-ink-950/40 to-transparent max-md:hidden"></div>
            <div class="absolute inset-x-0 top-0 h-32 bg-linear-to-b from-ink-950/80 to-transparent"></div>
            <div class="absolute inset-x-0 bottom-0 h-32 bg-linear-to-t from-ink-950 to-transparent"></div>
        </div>

        <div class="mx-auto flex max-w-6xl flex-col items-center gap-5 px-4 pt-2 pb-10 md:flex-row md:items-center md:gap-8 lg:pb-14">
            <img fetchpriority="high" src="{{ $server->logoUrl() }}" alt="{{ $server->name }}"
                class="logo-outline-strong h-24 w-auto shrink-0 object-contain sm:h-32 lg:h-40">

            <div class="w-full min-w-0 text-center md:text-left">
                <p class="text-xs font-bold uppercase tracking-[0.3em] text-gold-400">Store resmi</p>
                <h1 class="font-display text-3xl text-white [text-shadow:0_3px_12px_rgb(0_0_0/0.7)] sm:text-4xl">Belanja di {{ $server->name }}</h1>
                <p class="mt-1 text-sm text-iron-200 [text-shadow:0_2px_8px_rgb(0_0_0/0.8)]">Rank, kosmetik, dan item — bayar pakai QRIS, masuk otomatis ke akunmu.</p>

                {{-- Panel status: satu baris di desktop lebar, bertumpuk di layar lebih sempit. --}}
                <div class="mt-4 inline-flex max-w-full items-stretch divide-white/10 overflow-hidden rounded-xl border border-white/10 bg-ink-950/75 text-left backdrop-blur-md max-sm:w-full max-xl:flex-col max-xl:divide-y xl:divide-x">
                    @php
                        $serverStatus = app(\App\Services\ServerStatus::class);
                    @endphp
                    <div class="flex items-center gap-2.5 px-4 py-2.5 xl:gap-2 xl:px-3">
                        @if ($serverStatus->isOnline())
                            <span class="relative flex size-2.5 shrink-0">
                                <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60 motion-reduce:hidden"></span>
                                <span class="relative inline-flex size-2.5 rounded-full bg-emerald-400"></span>
                            </span>
                            <span class="text-sm"><span class="font-bold text-white">{{ number_format($serverStatus->onlineCount(), 0, ',', '.') }}</span> <span class="text-iron-300">pemain online</span></span>
                        @else
                            <span class="size-2.5 shrink-0 rounded-full bg-iron-500"></span>
                            <span class="text-sm text-iron-300">Server offline</span>
                        @endif
                    </div>

                    <button type="button" data-copy="{{ $server->address }}" title="Salin alamat server"
                        class="group flex items-center gap-2.5 px-4 py-2.5 xl:gap-2 xl:px-3 transition hover:bg-white/5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-iron-500">IP</span>
                        <span class="font-mono text-sm font-bold text-gold-300">{{ $server->address }}</span>
                        <span class="ml-auto flex items-center gap-1 text-xs text-iron-400 group-hover:text-white">
                            <x-icon name="copy" class="size-3.5" /> <span data-copy-label>Salin</span>
                        </span>
                    </button>

                    @if ($discordUrl)
                        <a href="{{ $discordUrl }}" target="_blank" rel="noopener" title="{{ $discordLabel }}" class="flex items-center gap-2.5 px-4 py-2.5 xl:gap-2 xl:px-3 transition hover:bg-white/5">
                            <x-icon name="discord" class="size-5 shrink-0 text-[#8b93f5]" />
                            <span class="text-sm">@if ($discordCounts)<span class="font-bold text-white">{{ number_format($discordCounts['members'], 0, ',', '.') }}</span> <span class="text-iron-300">member Discord</span>@else<span class="text-iron-300">Gabung Discord</span>@endif</span>
                            <x-icon name="external" class="ml-auto size-3.5 text-iron-500" />
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </section>

    @if (! $player)
        {{-- ============ FORM NICKNAME (wajib sebelum store tampil) ============ --}}
        <div class="mx-auto max-w-lg px-4 pb-20">
            <form method="POST" action="{{ route('server.store.access') }}" class="card p-5 sm:p-7" novalidate>
                @csrf

                <div class="flex items-center gap-4">
                    <img src="https://mc-heads.net/avatar/{{ old('nickname') ?: 'MHF_Question' }}/64" alt="" width="56" height="56" data-nickname-preview
                        class="size-14 shrink-0 rounded-md border-2 border-gold-400/60 bg-ink-700 [image-rendering:pixelated]">
                    <div>
                        <h1 class="font-display text-2xl text-white sm:text-3xl">Masuk ke Store</h1>
                        <p class="text-sm text-iron-400">Masukkan nickname Minecraft-mu. Item yang dibeli dikirim ke akun ini.</p>
                    </div>
                </div>

                {{-- Pilih edisi --}}
                <fieldset class="mt-6">
                    <legend class="text-xs font-bold uppercase tracking-wider text-iron-400">Kamu main di</legend>
                    <div class="mt-2 grid grid-cols-2 gap-3">
                        @foreach ($editions as $value => $edition)
                            <label class="group relative flex cursor-pointer items-center gap-3 rounded-xl border-2 border-white/10 bg-ink-950/50 p-3 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                                <input type="radio" name="edition" value="{{ $value }}" class="sr-only" @checked($selectedEdition === $value) required>
                                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-white/5 text-iron-300 transition group-has-checked:bg-gold-400 group-has-checked:text-ink-950">
                                    <x-icon :name="$edition['icon']" class="size-5" />
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-bold text-white">{{ $edition['name'] }}<span class="hidden sm:inline"> Edition</span></span>
                                    <span class="block text-xs/snug text-iron-400">{{ $edition['hint'] }}</span>
                                </span>
                                <x-icon name="check" class="absolute top-2 right-2 hidden size-4 text-gold-300 group-has-checked:block" />
                            </label>
                        @endforeach
                    </div>
                    @error('edition')
                        <p class="mt-2 text-sm text-red-400">{{ $message }}</p>
                    @enderror
                </fieldset>

                {{-- Nickname --}}
                <div class="mt-5">
                    <label for="nickname" class="text-xs font-bold uppercase tracking-wider text-iron-400">Nickname Minecraft</label>
                    <input id="nickname" name="nickname" type="text" value="{{ old('nickname') }}" maxlength="16" autocomplete="username" autocapitalize="off" spellcheck="false" required
                        placeholder="contoh: Panda" data-nickname-input
                        @class([
                            'mt-2 w-full rounded-xl border-2 bg-ink-950/70 px-4 py-3 font-mono text-lg font-bold text-gold-300 placeholder:font-sans placeholder:text-base placeholder:font-normal placeholder:text-iron-500 focus:outline-none',
                            'border-red-500/70 focus:border-red-400' => $errors->has('nickname'),
                            'border-white/10 focus:border-gold-400' => ! $errors->has('nickname'),
                        ])
                        @error('nickname') aria-invalid="true" aria-describedby="nickname-error" @enderror>
                    @error('nickname')
                        <p id="nickname-error" class="mt-2 text-sm text-red-400">{{ $message }}</p>
                    @else
                        <p class="mt-2 text-xs text-iron-400">Huruf besar-kecil harus sama persis dengan nickname di game.</p>
                    @enderror
                </div>

                <button type="submit" class="btn-block mt-6 w-full bg-gold-400 py-3 text-ink-950">
                    Lanjut ke Store <x-icon name="arrow-right" />
                </button>

                <p class="mt-4 rounded-lg bg-white/5 px-3 py-2.5 text-xs text-iron-300">
                    Belum pernah main? Join dulu ke <span class="font-mono font-bold text-gold-300">{{ $server->address }}</span> supaya akunmu terdaftar di server.
                </p>
            </form>
        </div>
    @else

    <div class="mx-auto max-w-6xl px-4 pb-16">
        {{-- ============ SAPAAN + PESANAN SAYA ============ --}}
        <div class="grid gap-4 md:grid-cols-[1fr_18rem]">
            <div class="card flex items-center gap-4 overflow-hidden p-4 max-sm:flex-wrap sm:p-5">
                <img src="https://mc-heads.net/body/{{ $player['name'] }}/96" alt="" width="48" height="96"
                    class="-mb-8 hidden h-24 w-auto self-end [image-rendering:pixelated] sm:block" loading="lazy">
                <div class="min-w-0 flex-1">
                    <p class="font-display text-xl text-gold-300 sm:text-2xl">Halo, {{ $player['name'] }}!</p>
                    <p class="text-sm text-iron-300">Semua item langsung masuk ke akun Minecraft-mu setelah pembayaran berhasil.</p>
                </div>
                @if ($playerRank)
                    @php
                        $playerRankPrefixUrl = $playerRank->typeImageUrl('prefix_path');
                        $playerRankIconUrl = $playerRank->typeImageUrl('icon_path');
                    @endphp
                    {{-- Rank permanen tertinggi pemain, diwarnai warna rank --}}
                    <div class="flex shrink-0 items-center gap-3 rounded-xl border border-(--rank)/40 bg-(--rank)/10 px-3 py-2 max-sm:order-last max-sm:w-full"
                        style="--rank: {{ $playerRank->type_attributes['color'] ?? '#f2c14e' }}">
                        @if ($playerRankIconUrl)
                            <img src="{{ $playerRankIconUrl }}" alt="" class="size-11 [image-rendering:pixelated] drop-shadow-[0_4px_8px_rgb(0_0_0/0.5)]">
                        @else
                            <x-icon name="crown" class="size-9 text-(--rank)" />
                        @endif
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-iron-400">Rank kamu</p>
                            @if ($playerRankPrefixUrl)
                                <img src="{{ $playerRankPrefixUrl }}" alt="{{ $playerRank->name }}" title="{{ $playerRank->name }}" class="mt-1 h-7 w-auto [image-rendering:pixelated]">
                            @else
                                <p class="font-display text-xl text-(--rank)">{{ $playerRank->name }}</p>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <a href="{{ route('server.orders.index') }}" class="group relative flex items-center justify-between gap-4 overflow-hidden rounded-xl border-2 border-gold-400 bg-linear-to-br from-gold-900 to-ink-900 p-4 shadow-[0_0_30px_rgb(var(--theme-rgb)/0.15)] transition hover:shadow-[0_0_40px_rgb(var(--theme-rgb)/0.3)] sm:p-5">
                <div class="pointer-events-none absolute -top-10 -right-6 size-32 rounded-full bg-gold-400/25 blur-2xl"></div>
                <div class="relative">
                    <p class="font-display text-2xl text-gold-gradient">Pesanan Saya</p>
                    <p class="text-sm text-iron-200">Cek status pembayaran & pengiriman</p>
                </div>
                <span class="relative grid size-12 shrink-0 place-items-center rounded-xl bg-gold-400 text-ink-950 shadow-[inset_0_-4px_0_rgb(0_0_0/0.25)] transition group-hover:scale-110">
                    <x-icon name="cart" class="size-6" />
                </span>
            </a>
        </div>

        {{-- ============ SIDEBAR + PRODUK ============ --}}
        {{-- HP/tablet: akun & kategori → produk → top customer & pembelian. Desktop: sidebar kiri, produk kanan. --}}
        <div class="mt-6 grid gap-6 lg:grid-cols-[18rem_1fr] lg:grid-rows-[auto_1fr]">
            {{-- Akun + kategori --}}
            <aside class="min-w-0 space-y-4 lg:col-start-1 lg:row-start-1">
                <div class="card flex items-center gap-3 p-3">
                    <img src="https://mc-heads.net/avatar/{{ $player['name'] }}/64" alt="" width="40" height="40"
                        class="size-10 rounded-md bg-ink-700 [image-rendering:pixelated]" loading="lazy">
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-white">{{ $player['name'] }}</p>
                        <p class="text-xs text-iron-400">{{ $editions[$player['edition']]['label'] }}</p>
                    </div>
                    <a href="{{ route('server.orders.index') }}" class="flex h-9 items-center gap-1.5 rounded-lg bg-white/5 px-3 text-xs font-semibold text-iron-200 transition hover:bg-white/10 hover:text-white" title="Pesanan saya">
                        <x-icon name="package" /> <span class="max-sm:sr-only lg:sr-only">Pesanan</span>
                    </a>
                    <form method="POST" action="{{ route('server.store.leave') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="grid size-9 place-items-center rounded-lg bg-white/5 text-iron-300 transition hover:bg-white/10 hover:text-white" aria-label="Ganti akun" title="Ganti akun">
                            <x-icon name="logout" />
                        </button>
                    </form>
                </div>

                <nav class="card p-2" aria-label="Kategori store">
                    <p class="px-3 pt-2 pb-1 text-xs font-bold uppercase tracking-wider text-iron-400">Kategori</p>
                    {{-- HP: chip geser horizontal; desktop: daftar vertikal --}}
                    <ul class="-mx-2 flex gap-2 overflow-x-auto px-2 pb-1 [scrollbar-width:none] lg:mx-0 lg:block lg:space-y-1 lg:overflow-visible lg:px-0 lg:pb-0 [&::-webkit-scrollbar]:hidden">
                        @forelse ($categories as $category)
                            @php $isSelected = $selectedCategory?->is($category); @endphp
                            <li class="shrink-0">
                                <a href="{{ route('server.store.category', $category->slug) }}" @class([
                                    'relative flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-semibold transition',
                                    'bg-gold-400/10 text-gold-300 lg:before:absolute lg:before:inset-y-2 lg:before:-left-2 lg:before:w-1 lg:before:rounded-r lg:before:bg-gold-400' => $isSelected,
                                    'bg-white/5 text-iron-200 hover:bg-white/10 hover:text-white lg:bg-transparent' => ! $isSelected,
                                ]) @if ($isSelected) aria-current="page" @endif>
                                    <x-icon :name="$category->icon" class="size-5" />
                                    {{ $category->name }}
                                    <span class="ml-auto rounded-full bg-white/8 px-2 text-xs text-iron-400">{{ $category->products_count }}</span>
                                </a>
                            </li>
                        @empty
                            <li class="px-3 py-2 text-sm text-iron-400">Belum ada kategori.</li>
                        @endforelse
                    </ul>
                </nav>
            </aside>

            {{-- Produk --}}
            <section class="min-w-0 lg:col-start-2 lg:row-span-2 lg:row-start-1" aria-labelledby="store-heading">
                @if ($selectedCategory)
                    <div class="card flex flex-wrap items-end justify-between gap-3 p-5">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.25em] text-amethyst-400">Store » {{ $selectedCategory->name }}</p>
                            <h1 id="store-heading" class="font-display text-3xl text-white">{{ $selectedCategory->name }}</h1>
                            @if ($selectedCategory->description)
                                <p class="mt-1 max-w-xl text-sm text-iron-400">{{ $selectedCategory->description }}</p>
                            @endif
                            @if ($standing->hasRank())
                                <p class="mt-2 text-sm text-iron-300">Rank permanen kamu: <span class="font-bold text-white">{{ $standing->ownedProduct->name }}</span>. Upgrade cukup bayar selisihnya. @if ($upgradeExample)<a href="#cara-upgrade" class="font-semibold text-gold-300 hover:underline">Lihat cara hitungnya</a>@endif</p>
                            @elseif ($upgradeExample)
                                <p class="mt-2 text-sm text-iron-300">Sudah punya rank permanen? Upgrade cukup bayar selisihnya. <a href="#cara-upgrade" class="font-semibold text-gold-300 hover:underline">Lihat cara hitungnya</a></p>
                            @endif
                        </div>
                        @if ($biggestDiscountPercent > 0)
                            <span class="flex items-center gap-1.5 rounded-lg bg-red-600/15 px-3 py-1.5 text-xs font-bold text-red-300">
                                <x-icon name="zap" class="size-3.5" /> Diskon hingga {{ $biggestDiscountPercent }}%
                            </span>
                        @endif
                    </div>

                    @if ($products->isEmpty())
                        <div class="card mt-4 grid place-items-center px-6 py-14 text-center">
                            <x-icon :name="$selectedCategory->icon" class="size-10 text-iron-500" />
                            <p class="mt-3 font-semibold text-white">Belum ada produk di {{ $selectedCategory->name }}</p>
                            <p class="mt-1 text-sm text-iron-400">Cek lagi nanti, ya!</p>
                        </div>
                    @else
                        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($products as $product)
                                @if ($selectedCategory->display_type === ProductDisplayType::Rank)
                                    <x-rank-card :product="$product" :quotes="$cardQuotes[$product->id] ?? null" />
                                @elseif ($selectedCategory->display_type === ProductDisplayType::Bundle)
                                    <x-bundle-card :product="$product" :quotes="$cardQuotes[$product->id] ?? null" />
                                @else
                                    <x-product-card :product="$product" />
                                @endif
                            @endforeach
                        </div>
                        @if ($upgradeExample)
                            <x-rank-upgrade-guide :example="$upgradeExample" :standing="$standing" class="mt-4" />
                        @endif
                    @endif
                @else
                    <div class="card grid place-items-center px-6 py-16 text-center">
                        <x-icon name="construction" class="size-10 text-iron-500" />
                        <h1 id="store-heading" class="mt-3 font-display text-2xl text-white">Store sedang disiapkan</h1>
                        <p class="mt-1 text-sm text-iron-400">Produk {{ $server->name }} akan segera tersedia.</p>
                    </div>
                @endif
            </section>

            {{-- Top customer + pembelian terbaru --}}
            <aside class="grid min-w-0 content-start gap-4 sm:grid-cols-2 lg:col-start-1 lg:row-start-2 lg:grid-cols-1">
                <x-top-customer-card :customer="$topCustomer" />
                <x-latest-buyers-card :buyers="$latestBuyers" />
            </aside>
        </div>
    </div>
    @endif
</x-layouts.app>
