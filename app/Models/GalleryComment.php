<?php

namespace App\Models;

use App\CommentStatus;
use Database\Factories\GalleryCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Komentar postingan gallery. Balasan (pemain atau staff) memakai parent_id ke komentar utama, hanya 1 tingkat.
 * Penyaringan link / kata terlarang & hash IP sama dengan komentar berita.
 */
#[Fillable(['gallery_post_id', 'parent_id', 'player_id', 'author_name', 'is_staff', 'body', 'status', 'held_reason', 'ip_hash'])]
class GalleryComment extends Model
{
    /** @use HasFactory<GalleryCommentFactory> */
    use HasFactory;

    public const MAX_LENGTH = 300;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CommentStatus::class,
            'is_staff' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<GalleryPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(GalleryPost::class, 'gallery_post_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', CommentStatus::Visible);
    }
}
