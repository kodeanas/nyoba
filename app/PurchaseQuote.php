<?php

namespace App;

use App\Models\Product;

/**
 * Harga yang benar-benar dibayar pemain untuk satu pilihan beli, setelah memperhitungkan rank yang sudah dimiliki.
 */
final readonly class PurchaseQuote
{
    /**
     * @param  int  $credit  potongan dari rank yang sudah dimiliki
     * @param  Product|null  $upgradeFrom  rank permanen lama yang dihitung sebagai potongan (upgrade)
     * @param  list<string>  $extraCommands  command tambahan setelah command produk (isi paket, hapus rank permanen lama)
     * @param  Product|null  $grantedRank  rank permanen yang didapat pemain dari pembelian ini
     * @param  string|null  $creditNote  keterangan potongan selain upgrade, mis. "Crescent sudah dimiliki"
     * @param  int|null  $discount  diskon yang dipakai; null = diskon pilihan dari harga normal. Saat ada potongan rank, diskon dihitung dari sisa harga setelah potongan.
     */
    public function __construct(
        public ProductOption $option,
        public int $price,
        public int $credit = 0,
        public ?Product $upgradeFrom = null,
        public bool $isOwned = false,
        public array $extraCommands = [],
        public ?Product $grantedRank = null,
        public ?string $creditNote = null,
        public ?int $discount = null,
    ) {}

    /**
     * Harga biasa pilihan ini (tanpa fitur upgrade).
     */
    public static function fullPrice(ProductOption $option): self
    {
        return new self($option, $option->finalPrice());
    }

    public function isUpgrade(): bool
    {
        return $this->upgradeFrom !== null;
    }

    public function hasCredit(): bool
    {
        return $this->credit > 0;
    }

    /**
     * Diskon dalam Rupiah yang benar-benar dipakai untuk harga ini.
     */
    public function discountAmount(): int
    {
        return $this->discount ?? $this->option->discountAmount();
    }

    public function hasDiscount(): bool
    {
        return $this->discountAmount() > 0;
    }

    /**
     * Sisa harga setelah potongan rank, yaitu dasar hitungan diskon persen. Null bila tidak perlu dijelaskan:
     * tanpa potongan, tanpa diskon, atau diskonnya nominal tetap.
     */
    public function percentDiscountBase(): ?int
    {
        return $this->hasCredit() && $this->hasDiscount() && $this->option->discountType === DiscountType::Percent
            ? $this->option->price - $this->credit
            : null;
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
