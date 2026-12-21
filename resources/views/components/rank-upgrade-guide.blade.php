@props(['example', 'standing'])

{{--
    Penjelasan upgrade rank untuk pembeli: contoh hitungan dari harga asli + aturannya.
    Angkanya dari App\Services\RankUpgrade::exampleQuote(), jadi selalu sama dengan harga saat beli.
    @var \App\PurchaseQuote $example  upgrade contoh (upgradeFrom → grantedRank)
    @var \App\RankStanding $standing  rank permanen pemain; tanpa rank = contoh umum
--}}
@php
    use App\Rupiah;
    use App\UpgradeOwnedPrice;

    $fromRank = $example->upgradeFrom;
    $toRank = $example->grantedRank;
    $isPlayersOwnUpgrade = $standing->ownedProduct?->is($fromRank) ?? false;
    $usesNormalPrice = $toRank->category->upgrade_owned_price === UpgradeOwnedPrice::Normal;
@endphp

<section id="cara-upgrade" {{ $attributes->merge(['class' => 'card scroll-mt-24 p-5 sm:p-6']) }} aria-labelledby="upgrade-guide-heading">
    <h2 id="upgrade-guide-heading" class="font-display text-2xl text-white">Cara hitung upgrade rank</h2>
    <p class="mt-1 max-w-2xl text-sm text-iron-300">Kalau sudah punya rank permanen, kamu tidak bayar penuh untuk rank permanen yang lebih tinggi. Nilai rank lamamu dipotong dulu dari harganya.</p>

    <div class="mt-5 grid gap-6 md:grid-cols-2">
        <div class="rounded-xl bg-ink-950/60 p-4 text-sm ring-1 ring-white/5">
            <p class="font-semibold text-white">{{ $isPlayersOwnUpgrade ? 'Harga untukmu' : 'Contoh' }}: {{ $fromRank->name }} ke {{ $toRank->name }}</p>
            <dl class="mt-3 space-y-2">
                <div class="flex justify-between gap-4">
                    <dt class="text-iron-400">Harga normal {{ $toRank->name }}</dt>
                    <dd class="shrink-0 text-iron-200">{{ Rupiah::format($example->option->price) }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-iron-400">{{ $example->creditLabel() }}</dt>
                    <dd class="shrink-0 font-semibold text-emerald-400">−{{ Rupiah::format($example->credit) }}</dd>
                </div>
                @if ($example->hasDiscount())
                    <div class="flex justify-between gap-4">
                        <dt class="text-iron-400">Diskon {{ $example->option->discountLabel() }}</dt>
                        <dd class="shrink-0 font-semibold text-emerald-400">−{{ Rupiah::format($example->discountAmount()) }}</dd>
                    </div>
                @endif
                <div class="flex justify-between gap-4 border-t border-white/8 pt-2">
                    <dt class="font-semibold text-white">Yang dibayar</dt>
                    <dd class="shrink-0 font-bold text-gold-300">{{ Rupiah::format($example->price) }}</dd>
                </div>
            </dl>
            @if ($example->hasDiscount())
                <div class="mt-4 rounded-lg border border-red-500/25 bg-red-500/10 p-3">
                    <p class="font-semibold text-white">{{ $toRank->name }} lagi diskon, kok hitungannya begini?</p>
                    <p class="mt-1 text-iron-300">
                        @if ($discountBase = $example->percentDiscountBase())
                            Diskon {{ ltrim($example->option->discountLabel(), '-') }} dihitung dari {{ Rupiah::format($discountBase) }}, yaitu sisa harga setelah {{ $example->creditLabel() }}. Bukan dari harga normal {{ Rupiah::format($example->option->price) }}.
                        @else
                            Harga normal dikurangi {{ $example->creditLabel() }} dulu, baru dikurangi diskonnya.
                        @endif
                    </p>
                </div>
            @endif
        </div>

        <ul class="list-disc space-y-2 pl-5 text-sm text-iron-300 marker:text-gold-400">
            <li>Potongan dihitung otomatis dari rank permanen di akun yang kamu pakai masuk store.</li>
            <li>Nilai rank lama memakai {{ $usesNormalPrice ? 'harga normalnya, walau rank itu sedang diskon' : 'harganya saat ini, termasuk diskon yang sedang berjalan' }}.</li>
            <li><strong class="text-white">Kalau rank tujuan sedang diskon:</strong> potongan rank lama dulu, baru diskon dari sisanya. Diskon persen jadi dihitung dari sisa harga, bukan dari harga normal.</li>
            <li>Hanya berlaku dari rank permanen ke rank permanen. Rank berdurasi dijual tanpa potongan.</li>
            <li>Setelah upgrade, rank lamamu diganti rank yang baru.</li>
            <li>Minimal pembayaran {{ Rupiah::format(\App\Services\RankUpgrade::MINIMUM_UPGRADE_PRICE) }}.</li>
        </ul>
    </div>
</section>
