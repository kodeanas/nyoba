<?php

namespace App\Services;

use App\Models\MinecraftPlayer;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\OrderStatus;
use App\ProductDisplayType;
use App\ProductOption;
use App\PurchaseQuote;
use App\RankStanding;
use App\UpgradeOwnedPrice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Upgrade rank bayar selisih. Rank permanen pemain diambil dari grup LuckPerms yang dilaporkan plugin,
 * ditambah pesanan rank permanen di website yang belum tercermin di laporan plugin.
 * Aktif per server setelah sinkron penuh pertama server itu yang membawa data grup diterima.
 */
class RankUpgrade
{
    /** Harga upgrade paling murah (nominal QRIS terkecil). */
    public const MINIMUM_UPGRADE_PRICE = Order::MINIMUM_PAYMENT;

    /**
     * Rank milik pemain per kategori, dihitung sekali per request.
     *
     * @var array<string, RankStanding>
     */
    private array $ownedRankCache = [];

    /**
     * Server per id, supaya kategori tidak memuat server-nya berulang kali.
     *
     * @var array<int, Server|null>
     */
    private array $serverCache = [];

    public function isActive(Server $server): bool
    {
        return $this->lastSyncAt($server) !== null;
    }

    public function lastSyncAt(Server $server): ?Carbon
    {
        return $server->ranks_synced_at;
    }

    public function markSynced(Server $server): void
    {
        $server->forceFill(['ranks_synced_at' => now()])->save();
    }

    private function isActiveFor(ProductCategory $category): bool
    {
        $server = $this->serverCache[$category->server_id] ??= $category->relationLoaded('server')
            ? $category->server
            : Server::query()->find($category->server_id);

        return $server !== null && $this->isActive($server);
    }

    /**
     * Rank permanen tertinggi pemain di kategori ini.
     */
    public function standingFor(ProductCategory $category, ?Player $player): RankStanding
    {
        if ($player === null || ! $category->usesRankUpgrade()) {
            return RankStanding::none();
        }

        return $this->ownedRankIn($category, $player);
    }

    /**
     * Rank permanen tertinggi pemain di semua kategori Rank server ini, untuk ditampilkan di store
     * (juga di kategori yang upgrade-nya mati). Null bila belum punya atau plugin belum pernah melapor.
     */
    public function displayRankFor(Server $server, ?Player $player): ?Product
    {
        if ($player === null) {
            return null;
        }

        return $server->productCategories()
            ->where('display_type', ProductDisplayType::Rank)
            ->get()
            ->map(fn (ProductCategory $category): RankStanding => $this->ownedRankIn($category, $player))
            ->filter(fn (RankStanding $standing): bool => $standing->hasRank())
            ->sortByDesc(fn (RankStanding $standing): int => $standing->ownedTier)
            ->first()
            ?->ownedProduct;
    }

    private function ownedRankIn(ProductCategory $category, Player $player): RankStanding
    {
        if (! $this->isActiveFor($category)) {
            return RankStanding::none();
        }

        return $this->ownedRankCache[$category->id.':'.$player->id] ??= $this->findOwnedRankIn($category, $player);
    }

    private function findOwnedRankIn(ProductCategory $category, Player $player): RankStanding
    {

        $rankProducts = $this->rankProductsOf($category);
        /** Dompet dari sesi lama (sebelum sinkron pemain aktif) belum punya UUID: cari lewat nickname. */
        $minecraftPlayers = MinecraftPlayer::query()->where('server_id', $category->server_id);
        $minecraftPlayer = $player->minecraft_uuid === null
            ? $minecraftPlayers->where('name_lower', mb_strtolower($player->name))->first()
            : $minecraftPlayers->where('uuid', $player->minecraft_uuid)->first();
        $groups = $minecraftPlayer?->permanentGroups() ?? [];
        $reportedAt = $minecraftPlayer?->groups_reported_at;

        $ownedProductIds = $rankProducts
            ->filter(fn (Product $product): bool => array_intersect($product->luckPermsGroups(), $groups) !== [])
            ->modelKeys();

        $orderedProductIds = Order::query()
            ->where('player_id', $player->id)
            ->whereIn('rank_product_id', $rankProducts->modelKeys())
            ->where(fn (Builder $query) => $query
                ->where('status', OrderStatus::Pending)
                ->orWhere(fn (Builder $completed) => $completed
                    ->where('status', OrderStatus::Completed)
                    ->when($reportedAt !== null, fn (Builder $afterReport) => $afterReport->where('processed_at', '>', $reportedAt))))
            ->pluck('rank_product_id')
            ->all();

        $owned = $rankProducts
            ->only([...$ownedProductIds, ...$orderedProductIds])
            ->sortByDesc(fn (Product $product): int => $product->rankTier())
            ->first();

        return $owned === null ? RankStanding::none() : new RankStanding($owned, $owned->rankTier());
    }

    /**
     * Harga semua pilihan beli produk untuk pemain dengan rank ini.
     *
     * @return non-empty-list<PurchaseQuote>
     */
    public function quotesFor(Product $product, RankStanding $standing): array
    {
        return array_map(fn (ProductOption $option): PurchaseQuote => $this->quote($product, $option, $standing), $product->purchaseOptions());
    }

    /**
     * Harga semua pilihan beli produk (rank, paket, atau produk biasa) untuk pemain ini.
     *
     * @return non-empty-list<PurchaseQuote>
     */
    public function quotesForPlayer(Product $product, ?Player $player): array
    {
        return array_map(fn (ProductOption $option): PurchaseQuote => $this->quoteFor($product, $option, $player), $product->purchaseOptions());
    }

    public function quoteFor(Product $product, ProductOption $option, ?Player $player): PurchaseQuote
    {
        if ($product->isBundle()) {
            return $this->bundleQuote($product, $option, $player);
        }

        return $this->quote($product, $option, $this->standingFor($product->category, $player));
    }

    /**
     * Harga paket. Isi paket dikirim lewat command semua isinya. Rank di dalam paket mengikuti saklar paket:
     * - OFF: rank sama/lebih tinggi sudah dimiliki → paket ditutup; selain itu harga penuh.
     * - ON : rank sama/lebih tinggi sudah dimiliki → dipotong harga rank itu dan rank-nya tidak dikirim;
     *        rank lebih rendah dimiliki → dipotong nilai rank lama (seperti upgrade).
     * Potongan rank dikurangkan dari harga normal paket dulu, baru diskon paket dihitung dari sisanya.
     */
    private function bundleQuote(Product $bundle, ProductOption $option, ?Player $player): PurchaseQuote
    {
        $rankItem = $bundle->bundleRankItem();
        $rank = $rankItem?->product;
        $standing = $rank !== null && $player !== null ? $this->ownedRankIn($rank->category, $player) : RankStanding::none();
        $isRankOwned = $rank !== null && $standing->covers($rank);
        $skipsRank = $isRankOwned && $bundle->creditsOwnedRank();

        $commands = [];
        foreach ($bundle->bundleItems() as $item) {
            if ($item->isRank() && $skipsRank) {
                continue;
            }

            $commands = [...$commands, ...$item->option->deliveryCommands];

            if ($item->isRank() && $item->product->category->usesRankUpgrade()) {
                $commands = [...$commands, ...$this->removalCommandsFor($item->product)];
            }
        }

        /** Command tambahan milik paket dijalankan setelah semua isi paket. */
        $commands = [...$commands, ...array_values(array_filter($option->deliveryCommands, fn (string $command): bool => trim($command) !== ''))];
        $option = $option->withDeliveryCommands([]);

        if ($isRankOwned && ! $bundle->creditsOwnedRank()) {
            return new PurchaseQuote($option, $option->finalPrice(), isOwned: true, extraCommands: $commands);
        }

        if ($skipsRank) {
            ['price' => $price, 'credit' => $credit, 'discount' => $discount] = $this->priceAfterCredit($option, $this->ownedValue($rank, $rank->category));

            return new PurchaseQuote($option, $price, credit: $credit, extraCommands: $commands, creditNote: "{$rank->name} sudah dimiliki", discount: $discount);
        }

        if ($rank === null || ! $standing->hasRank() || ! $bundle->creditsOwnedRank()) {
            return new PurchaseQuote($option, $option->finalPrice(), extraCommands: $commands, grantedRank: $rank);
        }

        ['price' => $price, 'credit' => $credit, 'discount' => $discount] = $this->priceAfterCredit($option, $this->ownedValue($standing->ownedProduct, $rank->category));

        return new PurchaseQuote(
            option: $option,
            price: $price,
            credit: $credit,
            upgradeFrom: $standing->ownedProduct,
            extraCommands: $commands,
            grantedRank: $rank,
            discount: $discount,
        );
    }

    /**
     * Harga satu pilihan: tercakup rank milik pemain → ditutup; Permanen di atas rank milik pemain → bayar selisih
     * (harga normal dikurangi nilai rank lama dulu, baru diskon dari sisanya); selain itu harga normal dikurangi diskon.
     * Pilihan Permanen di kategori upgrade selalu menghapus rank permanen di bawahnya. Rank custom dihitung sama, tapi
     * command-nya tidak dijalankan: admin yang memberi rank baru dan mencabut rank lama.
     */
    public function quote(Product $product, ProductOption $option, RankStanding $standing): PurchaseQuote
    {
        $category = $product->category;

        if (! $category->usesRankUpgrade()) {
            return PurchaseQuote::fullPrice($option);
        }

        $isPermanent = $option->durationDays === null;
        $finalPrice = $option->finalPrice();
        $extraCommands = $isPermanent ? $this->removalCommandsFor($product) : [];

        if ($standing->covers($product)) {
            return new PurchaseQuote($option, $finalPrice, isOwned: true, extraCommands: $extraCommands, grantedRank: $isPermanent ? $product : null);
        }

        if (! $isPermanent || ! $standing->hasRank()) {
            return new PurchaseQuote($option, $finalPrice, extraCommands: $extraCommands, grantedRank: $isPermanent ? $product : null);
        }

        ['price' => $price, 'credit' => $credit, 'discount' => $discount] = $this->priceAfterCredit($option, $this->ownedValue($standing->ownedProduct, $category));

        return new PurchaseQuote(
            option: $option,
            price: $price,
            credit: $credit,
            upgradeFrom: $standing->ownedProduct,
            extraCommands: $extraCommands,
            grantedRank: $product,
            discount: $discount,
        );
    }

    /**
     * Proyeksi harga upgrade untuk admin: dari tiap rank di bawah ke rank ini, dan dari rank ini ke tiap rank di atasnya.
     * Null bila rank ini tidak punya harga Permanen.
     *
     * @param  Product  $draft  rank dengan isian form yang belum disimpan
     * @param  Product|null  $saved  rank yang sama dengan harga tersimpan, untuk pembanding
     * @return array{from: list<array{rank: Product, quote: PurchaseQuote, savedPrice: int|null}>, to: list<array{rank: Product, quote: PurchaseQuote, savedPrice: int|null}>}|null
     */
    public function previewFor(Product $draft, ?Product $saved = null): ?array
    {
        if (! $this->isUpgradeRank($draft)) {
            return null;
        }

        $others = $this->rankProductsOf($draft->category)
            ->filter(fn (Product $rank): bool => $rank->id !== $draft->id && $this->isUpgradeRank($rank))
            ->sortBy(fn (Product $rank): int => $rank->rankTier());

        return [
            'from' => $others->filter(fn (Product $rank): bool => $rank->rankTier() < $draft->rankTier())
                ->map(fn (Product $rank): array => [
                    'rank' => $rank,
                    'quote' => $this->upgradeQuote($rank, $draft),
                    'savedPrice' => $saved === null ? null : $this->upgradeQuote($rank, $saved)?->price,
                ])->values()->all(),
            'to' => $others->filter(fn (Product $rank): bool => $rank->rankTier() > $draft->rankTier())
                ->map(fn (Product $rank): array => [
                    'rank' => $rank,
                    'quote' => $this->upgradeQuote($draft, $rank),
                    'savedPrice' => $saved === null ? null : $this->upgradeQuote($saved, $rank)?->price,
                ])->values()->all(),
        ];
    }

    /**
     * Harga upgrade permanen dari satu rank ke rank lain. Null bila bukan kenaikan atau salah satunya tidak ikut upgrade.
     */
    private function upgradeQuote(Product $from, Product $to): ?PurchaseQuote
    {
        if (! $this->isUpgradeRank($from) || ! $this->isUpgradeRank($to) || $from->rankTier() >= $to->rankTier()) {
            return null;
        }

        return $this->quote($to, $this->permanentOptionOf($to), new RankStanding($from, $from->rankTier()));
    }

    private function isUpgradeRank(Product $product): bool
    {
        $permanentOption = $this->permanentOptionOf($product);

        return $permanentOption !== null && $permanentOption->price > 0;
    }

    /**
     * Satu upgrade nyata untuk penjelasan di store. Diutamakan rank milik pemain → produk yang dibuka; selain itu
     * dua rank berurutan dari produk yang dijual, diutamakan rank tujuan yang sedang diskon. Null bila upgrade belum aktif atau tidak ada pasangan rank permanen.
     *
     * @param  Collection<int, Product>  $products  produk kategori ini yang sedang dijual
     */
    public function exampleQuote(ProductCategory $category, Collection $products, RankStanding $standing, ?Product $target = null): ?PurchaseQuote
    {
        if (! $category->usesRankUpgrade() || ! $this->isActiveFor($category)) {
            return null;
        }

        $ranks = $products
            ->filter(fn (Product $product): bool => $this->permanentOptionOf($product) !== null)
            ->sortBy(fn (Product $product): int => $product->rankTier())
            ->values();
        $nextRank = $target !== null && ! $standing->covers($target) ? $ranks->firstWhere('id', $target->id) : null;

        if ($standing->hasRank()) {
            $nextRank ??= $this->discountedOrFirst($ranks->reject(fn (Product $rank): bool => $standing->covers($rank)));
        }

        $ownedRank = $nextRank === null ? null : ($standing->ownedProduct
            ?? $ranks->last(fn (Product $rank): bool => $rank->rankTier() < $nextRank->rankTier()));

        if ($ownedRank === null) {
            $nextRank = $this->discountedOrFirst($ranks->skip(1));
            $ownedRank = $nextRank === null ? null : $ranks->last(fn (Product $rank): bool => $rank->rankTier() < $nextRank->rankTier());
        }

        return $nextRank === null || $ownedRank === null
            ? null
            : $this->quote($nextRank, $this->permanentOptionOf($nextRank), new RankStanding($ownedRank, $ownedRank->rankTier()));
    }

    /**
     * @param  Collection<int, Product>  $ranks  rank dengan pilihan Permanen, urut tingkat
     */
    private function discountedOrFirst(Collection $ranks): ?Product
    {
        return $ranks->first(fn (Product $rank): bool => $this->permanentOptionOf($rank)->hasDiscount()) ?? $ranks->first();
    }

    private function permanentOptionOf(Product $product): ?ProductOption
    {
        return collect($product->purchaseOptions())->first(fn (ProductOption $option): bool => $option->durationDays === null);
    }

    /**
     * Harga setelah potongan rank lama: harga normal dikurangi nilai rank lama dulu, baru diskon pilihan dihitung dari sisanya.
     * Jadi hasilnya tidak bisa minus walau hanya rank atas yang sedang diskon. Minimal MINIMUM_UPGRADE_PRICE;
     * potongan dibatasi supaya harga normal − potongan − diskon selalu sama dengan total bayar.
     *
     * @return array{price: int, credit: int, discount: int}
     */
    private function priceAfterCredit(ProductOption $option, int $ownedValue): array
    {
        $credit = min(max($ownedValue, 0), max($option->price - self::MINIMUM_UPGRADE_PRICE, 0));
        $remaining = $option->price - $credit;
        $price = max(self::MINIMUM_UPGRADE_PRICE, $remaining - $option->discountAmountFrom($remaining));

        return ['price' => $price, 'credit' => $credit, 'discount' => max($remaining - $price, 0)];
    }

    /**
     * Harga rank yang dimiliki: pilihan Permanen-nya (normal atau setelah diskon, sesuai pengaturan kategori).
     * Rank yang tidak lagi punya pilihan Permanen dihitung dari harga produknya.
     */
    public function ownedValue(Product $owned, ProductCategory $category): int
    {
        $owned->setRelation('category', $category);
        $permanentOption = $this->permanentOptionOf($owned);

        if ($permanentOption === null) {
            return (int) $owned->price;
        }

        return $category->upgrade_owned_price === UpgradeOwnedPrice::Current
            ? $permanentOption->finalPrice()
            : $permanentOption->price;
    }

    /**
     * Hapus semua rank permanen di bawah rank ini (rank sementara tidak tersentuh oleh `parent remove`).
     *
     * @return list<string>
     */
    public function removalCommandsFor(Product $product): array
    {
        return $this->rankProductsOf($product->category)
            ->filter(fn (Product $lower): bool => $lower->rankTier() < $product->rankTier())
            ->flatMap(fn (Product $lower): array => $lower->luckPermsGroups())
            ->unique()
            ->map(fn (string $group): string => "lp user {player} parent remove {$group}")
            ->values()
            ->all();
    }

    /**
     * Semua produk rank kategori (termasuk yang disembunyikan: rank lama tetap dihitung sebagai milik pemain).
     *
     * @return Collection<int, Product>
     */
    private function rankProductsOf(ProductCategory $category): Collection
    {
        return once(fn (): Collection => $category->products()->get()->each->setRelation('category', $category)->keyBy('id'));
    }
}
