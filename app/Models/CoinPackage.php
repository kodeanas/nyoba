<?php

namespace App\Models;

use Database\Factories\CoinPackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Paket top up Coin yang diatur admin (jumlah Coin + harga Rupiah). Berlaku untuk semua server. Tanpa bonus.
 */
#[Fillable(['name', 'coin_amount', 'price', 'badge', 'sort_order', 'is_active'])]
class CoinPackage extends Model
{
    /** @use HasFactory<CoinPackageFactory> */
    use HasFactory;

    /** Batas nominal per transaksi QRIS. */
    public const MIN_PRICE = 1_000;

    public const MAX_PRICE = 10_000_000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coin_amount' => 'integer',
            'price' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('price')->orderBy('id');
    }

    /**
     * @return HasMany<CoinTopUp, $this>
     */
    public function topUps(): HasMany
    {
        return $this->hasMany(CoinTopUp::class);
    }

    /**
     * Harga Rupiah per 1 Coin, dibulatkan — info kurs untuk admin.
     */
    public function pricePerCoin(): float
    {
        return $this->coin_amount > 0 ? round($this->price / $this->coin_amount, 2) : 0.0;
    }

    public static function formatRupiah(int|float $amount): string
    {
        $decimals = floor($amount) == $amount ? 0 : 2;

        return 'Rp'.number_format($amount, $decimals, ',', '.');
    }
}
