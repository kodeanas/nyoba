<?php

namespace App\Models;

use App\ProductDisplayType;
use App\ProductOption;
use App\UpgradeOwnedPrice;
use Database\Factories\ProductCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori store milik satu server. display_type menentukan bentuk kartu produk di store.
 */
#[Fillable(['server_id', 'name', 'slug', 'icon', 'display_type', 'description', 'duration_options', 'upgrade_enabled', 'upgrade_owned_price', 'sort_order', 'is_active'])]
class ProductCategory extends Model
{
    /** @use HasFactory<ProductCategoryFactory> */
    use HasFactory;

    /**
     * Ikon yang bisa dipilih admin (nama ikon di components/icon.blade.php).
     *
     * @var array<string, string>
     */
    public const ICONS = [
        'coins' => 'Koin',
        'crown' => 'Mahkota',
        'tag' => 'Tag',
        'fishing-rod' => 'Pancing',
        'package' => 'Paket',
        'gift' => 'Hadiah',
        'sword' => 'Pedang',
        'zap' => 'Petir',
        'trophy' => 'Piala',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'display_type' => ProductDisplayType::class,
            'duration_options' => 'array',
            'upgrade_enabled' => 'boolean',
            'upgrade_owned_price' => UpgradeOwnedPrice::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Batas jumlah pilihan durasi per kategori. */
    public const MAX_DURATION_OPTIONS = 6;

    /**
     * Pilihan durasi kategori, urut dari yang tersingkat; null = Permanen (selalu terakhir).
     * Kosong = produk di kategori ini dijual tanpa pilihan durasi.
     *
     * @return list<int|null>
     */
    public function durationOptionDays(): array
    {
        $days = [];
        $hasPermanent = false;

        foreach ($this->duration_options ?? [] as $value) {
            if ($value === null) {
                $hasPermanent = true;
            } elseif (is_numeric($value) && (int) $value > 0) {
                $days[] = (int) $value;
            }
        }

        $days = array_values(array_unique($days));
        sort($days);

        return $hasPermanent ? [...$days, null] : $days;
    }

    /**
     * Kategori Rank dengan upgrade bayar selisih yang dinyalakan admin.
     */
    public function usesRankUpgrade(): bool
    {
        return $this->upgrade_enabled && $this->display_type === ProductDisplayType::Rank;
    }

    public function hasDurationOptions(): bool
    {
        return $this->durationOptionDays() !== [];
    }

    /**
     * Ringkasan untuk admin, mis. "30 hari · 60 hari · Permanen".
     */
    public function durationOptionsSummary(): string
    {
        return implode(' · ', array_map(ProductOption::labelFor(...), $this->durationOptionDays()));
    }

    /**
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Kategori yang tampil di store.
     *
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
        $query->orderBy('sort_order')->orderBy('id');
    }
}
