<?php

namespace App;

use App\Models\Product;

/**
 * Satu isi paket: produk otomatis beserta pilihan belinya (mis. Crescent · Permanen, atau Balance 50K).
 */
final readonly class BundleItem
{
    public function __construct(
        public Product $product,
        public ProductOption $option,
    ) {}

    /**
     * Mis. "Crescent (Permanen)" atau "Balance 50K".
     */
    public function label(): string
    {
        return $this->option->isDurationOption ? "{$this->product->name} ({$this->option->label()})" : $this->product->name;
    }

    public function isRank(): bool
    {
        return $this->product->category?->display_type === ProductDisplayType::Rank;
    }

    /**
     * Harga satuan isi ini saat ini (setelah diskon produknya), untuk menghitung "hemat" paket.
     */
    public function valueCoins(): int
    {
        return $this->option->finalPriceCoins();
    }
}
