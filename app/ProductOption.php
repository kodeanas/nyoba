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
        public int $price,
        public ?DiscountType $discountType,
        public ?int $discountValue,
        public array $deliveryCommands,
        public bool $isDurationOption,
        public ?string $customLabel = null,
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
        return $this->customLabel ?? self::labelFor($this->durationDays);
    }

    /**
     * Keterangan pilihan yang disimpan di pesanan: durasi ("30 hari") atau jumlah custom balance ("$40.000").
     * Null untuk produk satu harga.
     */
    public function orderLabel(): ?string
    {
        return $this->isDurationOption || $this->customLabel !== null ? $this->label() : null;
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
     * Potongan dalam Rupiah (0 bila tanpa diskon).
     */
    public function discountAmount(): int
    {
        return $this->hasDiscount() ? $this->discountType->discountAmount($this->price, $this->discountValue) : 0;
    }

    /**
     * Potongan diskon untuk nominal tertentu, mis. sisa harga setelah potongan rank lama (persen dihitung dari nominal itu).
     */
    public function discountAmountFrom(int $amount): int
    {
        return $this->hasDiscount() ? $this->discountType->discountAmount($amount, $this->discountValue) : 0;
    }

    /**
     * Harga yang dibayar pemain setelah diskon.
     */
    public function finalPrice(): int
    {
        return $this->price - $this->discountAmount();
    }

    /**
     * Label diskon singkat, mis. "-25%" atau "-Rp5.000".
     */
    public function discountLabel(): ?string
    {
        return match (true) {
            ! $this->hasDiscount() => null,
            $this->discountType === DiscountType::Percent => "-{$this->discountValue}%",
            default => '-'.Rupiah::format($this->discountValue),
        };
    }

    /**
     * Pilihan yang sama dengan command lain (mis. command paket dipindah ke belakang isi paketnya).
     *
     * @param  list<string>  $deliveryCommands
     */
    public function withDeliveryCommands(array $deliveryCommands): self
    {
        return new self($this->key, $this->durationDays, $this->price, $this->discountType, $this->discountValue, $deliveryCommands, $this->isDurationOption, $this->customLabel);
    }

    /**
     * Persen hemat dibulatkan, untuk label promo.
     */
    public function discountPercent(): int
    {
        return (int) round($this->discountAmount() / max($this->price, 1) * 100);
    }
}
