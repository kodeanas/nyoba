@props(['category', 'packages'])

{{--
    @var \App\Models\ProductCategory $category  kategori Balance (tipe mata uang)
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Product> $packages
--}}

{{-- Section Balance in-game: dibeli pakai Coin. Mobile: carousel geser; sm ke atas: grid. --}}
<section {{ $attributes->merge(['class' => 'mx-auto max-w-6xl px-4']) }} data-carousel data-carousel-autoplay="false" aria-label="Paket Balance">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.25em] text-gold-400">Store » {{ $category->name }}</p>
            <h2 class="font-display text-3xl text-white">{{ $category->name }} In-Game</h2>
            <p class="mt-1 max-w-xl text-sm text-iron-400">Mata uang EvertaleMC untuk belanja di shop, lelang, dan jual-beli antar pemain. Masuk otomatis ke saldo akunmu.</p>
        </div>
        <a href="{{ route('evertalemc.store.category', $category->slug) }}" class="flex items-center gap-1 text-sm font-semibold text-gold-300 hover:text-gold-200">
            Lihat semua paket <x-icon name="arrow-right" />
        </a>
    </div>

    <div data-carousel-track class="mt-3 relative -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pt-3 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:overflow-visible sm:p-0 [&::-webkit-scrollbar]:hidden sm:mt-6 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($packages as $package)
            @php $isFeatured = filled($package->badge); @endphp
            <a href="{{ route('evertalemc.store.category', $category->slug) }}" @class([
                'group relative flex w-[70%] shrink-0 snap-start flex-col items-center rounded-2xl border bg-ink-900/80 px-4 py-6 text-center transition hover:-translate-y-1 sm:w-auto',
                'border-gold-400/70 shadow-[0_0_30px_rgb(242_193_78/0.15)]' => $isFeatured,
                'border-white/8 hover:border-gold-500/40' => ! $isFeatured,
            ])>
                @if ($isFeatured)
                    <span class="absolute -top-2.5 rounded-full bg-gold-400 px-2.5 py-0.5 text-[10px] font-black uppercase text-ink-950">{{ $package->badge }}</span>
                @endif

                <p class="text-xs font-semibold uppercase tracking-widest text-iron-400">{{ $package->name }}</p>
                <p class="mt-2 font-display text-3xl text-gold-300 sm:text-4xl">${{ number_format($package->type_attributes['amount'] ?? 0, 0, ',', '.') }}</p>

                <div class="mt-5 w-full border-t border-white/8 pt-4">
                    <x-coin-price :amount="$package->final_price_coins" :old="$package->hasDiscount() ? $package->price_coins : null" />
                </div>
            </a>
        @endforeach
    </div>

    {{-- Dot (mobile saja) --}}
    <div class="mt-3 flex justify-center gap-2 sm:hidden">
        @foreach ($packages as $package)
            <button type="button" data-carousel-dot aria-label="Ke paket {{ $package->name }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"
                class="h-2 w-2 rounded-full bg-white/25 transition-all aria-[current=true]:w-6 aria-[current=true]:bg-gold-400"></button>
        @endforeach
    </div>
</section>
