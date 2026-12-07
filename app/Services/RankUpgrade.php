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

    /**
     * Rank milik pemain per kategori, dihitung sekali per request.
     *
     * @var array<string, RankStanding>
     */
    private array $ownedRankCache = [];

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

        return $this->ownedRankCache[$category->id.':'.$player->id] ??= $this->findOwnedRankIn($category, $player);
    }

    private function findOwnedRankIn(ProductCategory $category, Player $player): RankStanding
    {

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
     */
    private function bundleQuote(Product $bundle, ProductOption $option, ?Player $player): PurchaseQuote
    {
        $finalPrice = $option->finalPriceCoins();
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
            return new PurchaseQuote($option, $finalPrice, isOwned: true, extraCommands: $commands);
        }

        if ($skipsRank) {
            $price = max(self::MINIMUM_UPGRADE_PRICE, $finalPrice - $this->ownedValue($rank, $rank->category));

            return new PurchaseQuote($option, $price, creditCoins: $finalPrice - $price, extraCommands: $commands, creditNote: "{$rank->name} sudah dimiliki");
        }

        if ($rank === null || ! $standing->hasRank() || ! $bundle->creditsOwnedRank()) {
            return new PurchaseQuote($option, $finalPrice, extraCommands: $commands, grantedRank: $rank);
        }

        $price = max(self::MINIMUM_UPGRADE_PRICE, $finalPrice - $this->ownedValue($standing->ownedProduct, $rank->category));

        return new PurchaseQuote(
            option: $option,
            priceCoins: $price,
            creditCoins: $finalPrice - $price,
            upgradeFrom: $standing->ownedProduct,
            extraCommands: $commands,
            grantedRank: $rank,
        );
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
            return new PurchaseQuote($option, $finalPrice, isOwned: true, extraCommands: $extraCommands, grantedRank: $isPermanent ? $product : null);
        }

        if (! $isPermanent || ! $standing->hasRank()) {
            return new PurchaseQuote($option, $finalPrice, extraCommands: $extraCommands, grantedRank: $isPermanent ? $product : null);
        }

        $price = max(self::MINIMUM_UPGRADE_PRICE, $finalPrice - $this->ownedValue($standing->ownedProduct, $category));

        return new PurchaseQuote(
            option: $option,
            priceCoins: $price,
            creditCoins: max($finalPrice - $price, 0),
            upgradeFrom: $standing->ownedProduct,
            extraCommands: $extraCommands,
            grantedRank: $product,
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
