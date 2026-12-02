<?php

namespace App\Models;

use App\BannerTone;
use Database\Factories\PromoBannerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Slide carousel promo di beranda server.
 */
#[Fillable([
    'server_id', 'badge_text', 'badge_icon', 'badge_tone', 'title', 'highlight', 'description',
    'cta_label', 'cta_url', 'tone', 'image_path', 'starts_at', 'ends_at', 'sort_order', 'is_active',
])]
class PromoBanner extends Model
{
    /** @use HasFactory<PromoBannerFactory> */
    use HasFactory;

    public const IMAGE_DIRECTORY = 'promo-banners';

    /** Rasio area gambar di banner (lebar : tinggi) dan ukuran yang disarankan untuk upload. */
    public const IMAGE_RATIO = '2:1';

    public const IMAGE_RECOMMENDED_SIZE = '1000 × 500 px';

    /** Ikon yang bisa dipilih untuk badge. */
    public const BADGE_ICONS = [
        'zap' => 'Petir',
        'crown' => 'Mahkota',
        'gift' => 'Hadiah',
        'clock' => 'Jam',
        'tag' => 'Label',
        'coins' => 'Koin',
        'trophy' => 'Piala',
        'trending' => 'Naik',
        'sword' => 'Pedang',
        'users' => 'Pemain',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tone' => BannerTone::class,
            'badge_tone' => BannerTone::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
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
     * Banner yang sedang tayang: aktif dan berada di dalam jadwal (bila jadwal diisi).
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Status tayang untuk daftar di admin.
     *
     * @return 'live'|'scheduled'|'ended'|'inactive'
     */
    public function scheduleStatus(): string
    {
        return match (true) {
            ! $this->is_active => 'inactive',
            $this->starts_at?->isFuture() ?? false => 'scheduled',
            $this->ends_at?->isPast() ?? false => 'ended',
            default => 'live',
        };
    }

    /**
     * URL gambar banner. Path "images/..." = aset bawaan di folder public; selain itu = hasil upload di disk public.
     */
    public function imageUrl(): ?string
    {
        if (! is_string($this->image_path) || $this->image_path === '') {
            return null;
        }

        return Product::isBundledImage($this->image_path) ? asset($this->image_path) : asset('storage/'.$this->image_path);
    }

    /**
     * Link ke situs lain (http/https dengan host berbeda) dibuka di tab baru.
     */
    public function ctaOpensInNewTab(): bool
    {
        $host = parse_url((string) $this->cta_url, PHP_URL_HOST);

        return is_string($host) && $host !== parse_url(config('app.url'), PHP_URL_HOST);
    }

    public function hasCta(): bool
    {
        return filled($this->cta_label) && filled($this->cta_url);
    }
}
