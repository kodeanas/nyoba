<?php

namespace App\Models;

use App\ServerTheme;
use Database\Factories\ServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Server Minecraft di Evertale Network (EvertaleMC, JackalsID, MythRavenMC, ClutchPvP).
 */
#[Fillable([
    'slug', 'name', 'logo_path', 'accent_color', 'address', 'bedrock_port', 'versions', 'modes',
    'tagline', 'subtitle', 'description', 'is_coming_soon', 'is_hidden', 'is_maintenance', 'maintenance_message', 'maintenance_until', 'sort_order', 'rules_intro', 'rules_updated_at',
    'webbridge_secret', 'webbridge_store_secret', 'players_synced_at', 'ranks_synced_at',
    'theme_color', 'icon_path', 'hero_image_path', 'hero_video_path', 'hero_overlay',
])]
#[Hidden(['webbridge_secret', 'webbridge_store_secret'])]
class Server extends Model
{
    /** @use HasFactory<ServerFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'hero_overlay' => self::DEFAULT_HERO_OVERLAY,
    ];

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
            'hero_overlay' => 'integer',
            'sort_order' => 'integer',
            'rules_updated_at' => 'datetime',
            'webbridge_secret' => 'encrypted',
            'webbridge_store_secret' => 'encrypted',
            'players_synced_at' => 'datetime',
            'ranks_synced_at' => 'datetime',
        ];
    }

    /** Folder upload logo, ikon, dan background hero server. */
    public const IMAGE_DIRECTORY = 'servers';

    /** Kegelapan overlay hero bawaan (persen). */
    public const DEFAULT_HERO_OVERLAY = 55;

    /**
     * Server utama: dipakai bila halaman tidak berada di bawah /{server} (landing, halaman legal, 404),
     * dan memakai secret plugin dari .env bila secret di panel masih kosong (server ini sudah memakai plugin sebelum multi-server).
     */
    public const PRIMARY_SLUG = 'evertalemc';

    /** Nama plugin => [kolom secret di tabel servers, key config .env untuk server utama]. */
    public const WEBBRIDGE_SECRETS = [
        'statistic' => ['webbridge_secret', 'services.webbridge.secret'],
        'store' => ['webbridge_store_secret', 'services.webbridge.store_secret'],
    ];

    private const CURRENT_BINDING = 'server.current';

    /**
     * Server yang sedang dibuka: dari URL publik /{server}, server yang dikelola di panel admin,
     * atau server pengirim kiriman plugin. Selain itu server utama.
     */
    public static function current(): ?self
    {
        if (app()->bound(self::CURRENT_BINDING)) {
            return app(self::CURRENT_BINDING);
        }

        return once(fn (): ?self => static::query()->where('slug', self::PRIMARY_SLUG)->first());
    }

    /**
     * Server halaman /{server} yang sedang dibuka (selalu ada di dalam route server.*).
     */
    public static function currentOrFail(): self
    {
        return static::current() ?? abort(404);
    }

    public static function setCurrent(self $server): void
    {
        app()->instance(self::CURRENT_BINDING, $server);
    }

    /**
     * Website server ini bisa dibuka pengunjung (tidak Coming Soon dan tidak disembunyikan).
     */
    public function isPublic(): bool
    {
        return ! $this->is_coming_soon && ! $this->is_hidden;
    }

    /**
     * Secret plugin ("statistic" = EvertaleWebStatistic, "store" = EvertaleStore). Kosong = plugin server ini belum bisa mengirim data.
     */
    public function webbridgeSecret(string $plugin): string
    {
        [$column, $legacyConfigKey] = self::WEBBRIDGE_SECRETS[$plugin];

        if (filled($this->{$column})) {
            return (string) $this->{$column};
        }

        return $this->slug === self::PRIMARY_SLUG ? (string) config($legacyConfigKey) : '';
    }

    /**
     * Secret plugin masih diambil dari .env (belum pernah dibuat dari panel).
     */
    public function usesEnvWebbridgeSecret(string $plugin): bool
    {
        [$column, $legacyConfigKey] = self::WEBBRIDGE_SECRETS[$plugin];

        return blank($this->{$column}) && $this->slug === self::PRIMARY_SLUG && filled(config($legacyConfigKey));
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
     * Ikon kecil (navbar & favicon website server). Null = pakai ikon network.
     */
    public function iconUrl(): ?string
    {
        return self::uploadedUrl($this->icon_path);
    }

    public function heroImageUrl(): ?string
    {
        return self::uploadedUrl($this->hero_image_path);
    }

    public function heroVideoUrl(): ?string
    {
        return self::uploadedUrl($this->hero_video_path);
    }

    /**
     * Background hero sendiri (gambar dan/atau video). False = video bawaan Evertale.
     */
    public function hasCustomHero(): bool
    {
        return filled($this->hero_image_path) || filled($this->hero_video_path);
    }

    /**
     * Warna utama website server ini. Null = warna bawaan (emas).
     */
    public function theme(): ?ServerTheme
    {
        return ServerTheme::fromHex($this->theme_color);
    }

    private static function uploadedUrl(?string $path): ?string
    {
        return blank($path) ? null : asset('storage/'.$path);
    }

    /**
     * Beranda server ini, atau null bila website-nya belum dibuka (Coming Soon / disembunyikan).
     */
    public function homeUrl(): ?string
    {
        return $this->isPublic() ? route('server.home', ['server' => $this]) : null;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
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
