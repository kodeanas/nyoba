<?php

namespace App\Models;

use Database\Factories\ServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;

/**
 * Server Minecraft di Evertale Network (EvertaleMC, JackalsID, MythRavenMC, ClutchPvP).
 */
#[Fillable([
    'slug', 'name', 'logo_path', 'accent_color', 'address', 'bedrock_port', 'versions', 'modes',
    'tagline', 'subtitle', 'description', 'is_coming_soon', 'is_hidden', 'is_maintenance', 'maintenance_message', 'maintenance_until', 'sort_order', 'rules_intro', 'rules_updated_at',
])]
class Server extends Model
{
    /** @use HasFactory<ServerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_coming_soon' => 'boolean',
            'is_hidden' => 'boolean',
            'is_maintenance' => 'boolean',
            'bedrock_port' => 'integer',
            'sort_order' => 'integer',
            'rules_updated_at' => 'datetime',
        ];
    }

    /** Folder upload logo server. */
    public const IMAGE_DIRECTORY = 'servers';

    /**
     * Server yang sedang punya website sendiri (EvertaleMC). Dimuat sekali per request untuk layout.
     */
    public static function current(): ?self
    {
        return once(fn (): ?self => static::query()->where('slug', 'evertalemc')->first());
    }

    /**
     * URL logo. Path "images/..." = aset bawaan di folder public; selain itu = hasil upload di disk public.
     */
    public function logoUrl(): ?string
    {
        if (blank($this->logo_path)) {
            return null;
        }

        return Product::isBundledImage($this->logo_path) ? asset($this->logo_path) : asset('storage/'.$this->logo_path);
    }

    /**
     * Beranda server ini, atau null bila belum punya website (Coming Soon / route belum ada).
     */
    public function homeUrl(): ?string
    {
        $routeName = $this->slug.'.home';

        return ! $this->is_coming_soon && Route::has($routeName) ? route($routeName) : null;
    }

    /**
     * @return HasMany<ProductCategory, $this>
     */
    public function productCategories(): HasMany
    {
        return $this->hasMany(ProductCategory::class);
    }

    /**
     * Produk aktif di kategori aktif server ini (untuk store publik). 404 bila tidak ada / disembunyikan.
     */
    public function findActiveProduct(string $categorySlug, string $productSlug): Product
    {
        $category = $this->productCategories()->active()->where('slug', $categorySlug)->firstOrFail();

        return $category->products()->active()->onSale()->where('slug', $productSlug)->firstOrFail()->setRelation('category', $category);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<VoteSite, $this>
     */
    public function voteSites(): HasMany
    {
        return $this->hasMany(VoteSite::class);
    }

    /**
     * @return HasMany<GalleryPost, $this>
     */
    public function galleryPosts(): HasMany
    {
        return $this->hasMany(GalleryPost::class);
    }

    /**
     * @return HasMany<GalleryAlbum, $this>
     */
    public function galleryAlbums(): HasMany
    {
        return $this->hasMany(GalleryAlbum::class);
    }

    /**
     * @return HasMany<RuleSection, $this>
     */
    public function ruleSections(): HasMany
    {
        return $this->hasMany(RuleSection::class);
    }

    /**
     * @return HasMany<PromoBanner, $this>
     */
    public function promoBanners(): HasMany
    {
        return $this->hasMany(PromoBanner::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
