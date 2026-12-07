<?php

namespace App;

/**
 * Satu pilihan beli sebuah produk: harga, diskon, dan command pengirimannya.
 * Produk biasa punya satu pilihan (dari kolom produk). Produk di kategori berpilihan durasi punya satu pilihan per durasi.
 */
final readonly class ProductOption
{
    /** Kunci pilihan untuk produk tanpa pilihan durasi. */
    public const DEFAULT_KEY = 'default';

    public const PERMANENT_KEY = 'permanen';

    /**
     * @param  list<string>  $deliveryCommands
     */
    public function __construct(
        public string $key,
        public ?int $durationDays,
        public int $priceCoins,
        public ?DiscountType $discountType,
        public ?int $discountValue,
        public array $deliveryCommands,
        public bool $isDurationOption,
    ) {}

    /**
     * Kunci pilihan durasi: "30" untuk 30 hari, "permanen" untuk tanpa batas.
     */
    public static function keyFor(?int $durationDays): string
    {
        return $durationDays === null ? self::PERMANENT_KEY : (string) $durationDays;
    }

    /**
     * Nama pilihan durasi: "30 hari" / "Permanen".
     */
    public static function labelFor(?int $durationDays): string
    {
        return $durationDays === null ? 'Permanen' : "{$durationDays} hari";
    }

    public function label(): string
    {
        return self::labelFor($this->durationDays);
    }

    /**
     * Teks masa berlaku: "Berlaku 30 hari" / "Permanen".
     */
    public function validityLabel(): string
    {
        return $this->durationDays === null ? 'Permanen' : "Berlaku {$this->durationDays} hari";
    }

    public function hasDiscount(): bool
    {
        return $this->discountType !== null && $this->discountValue > 0;
    }

    /**
     * Potongan dalam Coin (0 bila tanpa diskon).
     */
    public function discountCoins(): int
    {
        return $this->hasDiscount() ? $this->discountType->discountCoins($this->priceCoins, $this->discountValue) : 0;
    }

    /**
     * Harga yang dibayar pemain setelah diskon.
     */
    public function finalPriceCoins(): int
    {
        return $this->priceCoins - $this->discountCoins();
    }

    /**
     * Label diskon singkat, mis. "-25%" atau "-50 Coin".
     */
    public function discountLabel(): ?string
    {
        return match (true) {
            ! $this->hasDiscount() => null,
            $this->discountType === DiscountType::Percent => "-{$this->discountValue}%",
            default => '-'.number_format($this->discountValue, 0, ',', '.').' Coin',
        };
    }

    /**
     * Pilihan yang sama dengan command lain (mis. command paket dipindah ke belakang isi paketnya).
     *
     * @param  list<string>  $deliveryCommands
     */
    public function withDeliveryCommands(array $deliveryCommands): self
    {
        return new self($this->key, $this->durationDays, $this->priceCoins, $this->discountType, $this->discountValue, $deliveryCommands, $this->isDurationOption);
    }

    /**
     * Persen hemat dibulatkan, untuk label promo.
     */
    public function discountPercent(): int
    {
        return (int) round($this->discountCoins() / max($this->priceCoins, 1) * 100);
    }
}
