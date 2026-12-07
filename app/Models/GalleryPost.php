<?php

namespace App\Models;

use App\CommentStatus;
use App\Models\Concerns\Likeable;
use Database\Factories\GalleryPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Postingan gallery (gaya Instagram): beberapa foto / video YouTube, keterangan, like, dan komentar.
 */
#[Fillable(['server_id', 'gallery_album_id', 'caption', 'builder_name', 'is_pinned', 'comments_close_at', 'published_at'])]
class GalleryPost extends Model
{
    /** @use HasFactory<GalleryPostFactory> */
    use HasFactory;

    use Likeable;

    /** Folder foto gallery di disk public. */
    public const IMAGE_DIRECTORY = 'gallery';

    /** Maksimal foto + video dalam satu postingan. */
    public const MAX_MEDIA = 10;

    /** Postingan yang terbit kurang dari sekian hari mendapat label "Baru". */
    public const NEW_BADGE_DAYS = 7;

    /** Jumlah postingan per halaman grid (kelipatan 3 kolom). */
    public const PER_PAGE = 18;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'comments_close_at' => 'datetime',
            'published_at' => 'datetime',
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
     * @return BelongsTo<GalleryAlbum, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(GalleryAlbum::class, 'gallery_album_id');
    }

    /**
     * @return HasMany<GalleryMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(GalleryMedia::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Media pertama = sampul di grid.
     *
     * @return HasOne<GalleryMedia, $this>
     */
    public function cover(): HasOne
    {
        return $this->hasOne(GalleryMedia::class)->oldestOfMany(['sort_order', 'id']);
    }

    /**
     * @return HasMany<GalleryComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(GalleryComment::class);
    }

    /**
     * @return HasMany<GalleryComment, $this>
     */
    public function visibleComments(): HasMany
    {
        return $this->comments()->where('status', CommentStatus::Visible);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * Urutan tampil publik: yang dipin dulu, lalu terbaru.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForVisitors(Builder $query): void
    {
        $query->published()->orderByDesc('is_pinned')->orderByDesc('published_at')->orderByDesc('id');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && ! $this->published_at->isFuture();
    }

    /**
     * @return 'published'|'scheduled'|'draft'
     */
    public function publicationStatus(): string
    {
        return match (true) {
            $this->published_at === null => 'draft',
            $this->published_at->isFuture() => 'scheduled',
            default => 'published',
        };
    }

    public function isNew(): bool
    {
        return $this->isPublished() && $this->published_at->greaterThan(now()->subDays(self::NEW_BADGE_DAYS));
    }

    public function commentsAreOpen(): bool
    {
        return $this->comments_close_at === null || $this->comments_close_at->isFuture();
    }

    /**
     * Mode komentar untuk form admin: selalu dibuka, dibuka sampai tanggal tertentu, atau ditutup.
     *
     * @return 'open'|'until'|'closed'
     */
    public function commentsMode(): string
    {
        return match (true) {
            $this->comments_close_at === null => 'open',
            $this->comments_close_at->isFuture() => 'until',
            default => 'closed',
        };
    }
}
