<?php

namespace App\Models;

use App\ProductDisplayType;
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
#[Fillable(['server_id', 'name', 'slug', 'icon', 'display_type', 'description', 'sort_order', 'is_active'])]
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
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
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
