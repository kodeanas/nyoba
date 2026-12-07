<?php

namespace App;

use App\Models\Product;

/**
 * Harga yang benar-benar dibayar pemain untuk satu pilihan beli, setelah memperhitungkan rank yang sudah dimiliki.
 */
final readonly class PurchaseQuote
{
    /**
     * @param  int  $creditCoins  potongan dari rank yang sudah dimiliki
     * @param  Product|null  $upgradeFrom  rank permanen lama yang dihitung sebagai potongan (upgrade)
     * @param  list<string>  $extraCommands  command tambahan setelah command produk (isi paket, hapus rank permanen lama)
     * @param  Product|null  $grantedRank  rank permanen yang didapat pemain dari pembelian ini
     * @param  string|null  $creditNote  keterangan potongan selain upgrade, mis. "Crescent sudah dimiliki"
     */
    public function __construct(
        public ProductOption $option,
        public int $priceCoins,
        public int $creditCoins = 0,
        public ?Product $upgradeFrom = null,
        public bool $isOwned = false,
        public array $extraCommands = [],
        public ?Product $grantedRank = null,
        public ?string $creditNote = null,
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

    public function hasCredit(): bool
    {
        return $this->creditCoins > 0;
    }

    /**
     * Mis. "Potongan Noctis" (upgrade) atau "Crescent sudah dimiliki" (rank paket yang sudah dipunya).
     */
    public function creditLabel(): string
    {
        return $this->creditNote ?? 'Potongan '.$this->upgradeFrom?->name;
    }

    public function grantsPermanentRank(): bool
    {
        return $this->grantedRank !== null;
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
