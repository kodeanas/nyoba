<?php

namespace App\Models;

use Database\Factories\VoteSiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Situs vote milik satu server. Vote-nya sendiri masuk ke server Minecraft lewat Votifier, bukan ke website.
 */
#[Fillable(['server_id', 'name', 'vote_url', 'description', 'logo_path', 'cooldown_hours', 'sort_order', 'is_active'])]
class VoteSite extends Model
{
    /** @use HasFactory<VoteSiteFactory> */
    use HasFactory;

    public const IMAGE_DIRECTORY = 'vote-sites';

    /** Awalan nickname pemain Bedrock (Floodgate). */
    public const BEDROCK_PREFIX = '.';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cooldown_hours' => 'integer',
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

    public function logoUrl(): ?string
    {
        if (blank($this->logo_path)) {
            return null;
        }

        return Product::isBundledImage($this->logo_path) ? asset($this->logo_path) : asset('storage/'.$this->logo_path);
    }

    /**
     * Nama domain untuk ditampilkan, mis. minecraft-mp.com.
     */
    public function host(): string
    {
        return preg_replace('/^www\./', '', (string) parse_url($this->vote_url, PHP_URL_HOST));
    }

    public function cooldownLabel(): string
    {
        return $this->cooldown_hours % 24 === 0
            ? ($this->cooldown_hours === 24 ? 'tiap hari' : 'tiap '.($this->cooldown_hours / 24).' hari')
            : "tiap {$this->cooldown_hours} jam";
    }
}
