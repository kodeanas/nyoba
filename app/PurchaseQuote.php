<?php

namespace App;

use App\Models\Product;

/**
 * Harga yang benar-benar dibayar pemain untuk satu pilihan beli, setelah memperhitungkan rank yang sudah dimiliki.
 */
final readonly class PurchaseQuote
{
    /**
     * @param  list<string>  $extraCommands  command tambahan setelah command produk (mis. hapus rank permanen lama)
     */
    public function __construct(
        public ProductOption $option,
        public int $priceCoins,
        public int $creditCoins = 0,
        public ?Product $upgradeFrom = null,
        public bool $isOwned = false,
        public array $extraCommands = [],
        public bool $grantsPermanentRank = false,
    ) {}

    /**
     * Harga biasa pilihan ini (tanpa fitur upgrade).
     */
    public static function fullPrice(ProductOption $option): self
    {
        return new self($option, $option->finalPriceCoins());
    }

    public function isUpgrade(): bool
    {
        return $this->upgradeFrom !== null;
    }

    /**
     * Pilihan ini bisa dibeli (tidak tercakup rank yang sudah dimiliki).
     */
    public function isAvailable(): bool
    {
        return ! $this->isOwned;
    }

    /**
     * Semua command pengiriman: milik pilihan produk, lalu command tambahan.
     *
     * @return list<string>
     */
    public function deliveryCommands(): array
    {
        return [...$this->option->deliveryCommands, ...$this->extraCommands];
    }
}
