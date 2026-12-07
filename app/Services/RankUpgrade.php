<?php

namespace App\Services;

use App\Models\MinecraftPlayer;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\Setting;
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
 * Aktif setelah sinkron penuh pertama yang membawa data grup diterima.
 */
class RankUpgrade
{
    /** Key setting: epoch detik sinkron penuh terakhir yang membawa data grup. */
    public const SYNCED_AT_SETTING = 'minecraft_ranks_synced_at';

    /** Harga upgrade paling murah. */
    public const MINIMUM_UPGRADE_PRICE = 1;

    public function isActive(): bool
    {
        return $this->lastSyncAt() !== null;
    }

    public function lastSyncAt(): ?Carbon
    {
        $timestamp = Setting::get(self::SYNCED_AT_SETTING);

        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : null;
    }

    public function markSynced(): void
    {
        Setting::put(self::SYNCED_AT_SETTING, (string) now()->getTimestamp());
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
        if (! $this->isActive()) {
            return RankStanding::none();
        }

        $rankProducts = $this->rankProductsOf($category);
        /** Dompet dari sesi lama (sebelum sinkron pemain aktif) belum punya UUID: cari lewat nickname. */
        $minecraftPlayer = $player->minecraft_uuid === null
            ? MinecraftPlayer::query()->where('name_lower', mb_strtolower($player->name))->first()
            : MinecraftPlayer::query()->where('uuid', $player->minecraft_uuid)->first();
        $groups = $minecraftPlayer?->permanentGroups() ?? [];
        $reportedAt = $minecraftPlayer?->groups_reported_at;

        $ownedProductIds = $rankProducts
            ->filter(fn (Product $product): bool => array_intersect($product->luckPermsGroups(), $groups) !== [])
            ->modelKeys();

        $orderedProductIds = Order::query()
            ->where('player_id', $player->id)
            ->where('grants_permanent_rank', true)
            ->whereIn('product_id', $rankProducts->modelKeys())
            ->where(fn (Builder $query) => $query
                ->where('status', OrderStatus::Pending)
                ->orWhere(fn (Builder $completed) => $completed
                    ->where('status', OrderStatus::Completed)
                    ->when($reportedAt !== null, fn (Builder $afterReport) => $afterReport->where('processed_at', '>', $reportedAt))))
            ->pluck('product_id')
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
     * Harga satu pilihan: tercakup rank milik pemain → ditutup; Permanen di atas rank milik pemain → bayar selisih;
     * selain itu harga penuh. Pilihan Permanen di kategori upgrade selalu menghapus rank permanen di bawahnya.
     */
    public function quote(Product $product, ProductOption $option, RankStanding $standing): PurchaseQuote
    {
        $category = $product->category;

        if (! $category->usesRankUpgrade()) {
            return PurchaseQuote::fullPrice($option);
        }

        $isPermanent = $option->durationDays === null;
        $finalPrice = $option->finalPriceCoins();
        $extraCommands = $isPermanent ? $this->removalCommandsFor($product) : [];

        if ($standing->covers($product)) {
            return new PurchaseQuote($option, $finalPrice, isOwned: true, extraCommands: $extraCommands, grantsPermanentRank: $isPermanent);
        }

        if (! $isPermanent || ! $standing->hasRank()) {
            return new PurchaseQuote($option, $finalPrice, extraCommands: $extraCommands, grantsPermanentRank: $isPermanent);
        }

        $price = max(self::MINIMUM_UPGRADE_PRICE, $finalPrice - $this->ownedValue($standing->ownedProduct, $category));

        return new PurchaseQuote(
            option: $option,
            priceCoins: $price,
            creditCoins: max($finalPrice - $price, 0),
            upgradeFrom: $standing->ownedProduct,
            extraCommands: $extraCommands,
            grantsPermanentRank: true,
        );
    }

    /**
     * Harga rank yang dimiliki: pilihan Permanen-nya (normal atau setelah diskon, sesuai pengaturan kategori).
     * Rank yang tidak lagi punya pilihan Permanen dihitung dari harga produknya.
     */
    public function ownedValue(Product $owned, ProductCategory $category): int
    {
        $owned->setRelation('category', $category);
        $permanentOption = collect($owned->purchaseOptions())->first(fn (ProductOption $option): bool => $option->durationDays === null);

        if ($permanentOption === null) {
            return (int) $owned->price_coins;
        }

        return $category->upgrade_owned_price === UpgradeOwnedPrice::Current
            ? $permanentOption->finalPriceCoins()
            : $permanentOption->priceCoins;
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
