<?php

namespace App;

use App\Models\Product;

/**
 * Rank permanen tertinggi milik pemain di satu kategori Rank berfitur upgrade.
 * Tanpa rank (atau upgrade belum aktif) = semua rank dijual harga penuh dan tidak ada yang ditutup.
 */
final readonly class RankStanding
{
    public function __construct(
        public ?Product $ownedProduct,
        public int $ownedTier,
    ) {}

    public static function none(): self
    {
        return new self(null, 0);
    }

    public function hasRank(): bool
    {
        return $this->ownedProduct !== null;
    }

    /**
     * Rank ini sama atau di bawah rank yang sudah dimiliki → tidak bisa dibeli lagi.
     */
    public function covers(Product $product): bool
    {
        return $this->hasRank() && $product->rankTier() <= $this->ownedTier;
    }
}
