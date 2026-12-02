<?php

namespace App\Models;

use App\CommentStatus;
use App\Models\Concerns\Likeable;
use Database\Factories\NewsCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Komentar berita. Komentar pemain = tanpa parent; balasan staff = parent_id terisi & is_staff.
 */
#[Fillable(['news_post_id', 'parent_id', 'player_id', 'author_name', 'is_staff', 'body', 'status', 'held_reason', 'ip_hash'])]
class NewsComment extends Model
{
    /** @use HasFactory<NewsCommentFactory> */
    use HasFactory;

    use Likeable;

    public const MAX_LENGTH = 500;

    /** Komentar otomatis masuk "Perlu ditinjau" setelah dilaporkan sebanyak ini oleh pemain berbeda. */
    public const REPORTS_TO_HOLD = 3;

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
     * @return BelongsTo<NewsPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(NewsPost::class, 'news_post_id');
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
     * @return HasMany<NewsCommentReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(NewsCommentReport::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', CommentStatus::Visible);
    }

    /**
     * Hash IP (HMAC dengan APP_KEY) — IP asli tidak disimpan, tapi tetap bisa dipakai untuk batasan & blokir.
     */
    public static function hashIp(?string $ip): ?string
    {
        return $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
    }

    /**
     * Alasan komentar ditahan untuk ditinjau admin (berisi link / kata terlarang), atau null bila aman.
     *
     * @param  list<string>  $bannedWords
     */
    public static function holdReasonFor(string $body, array $bannedWords): ?string
    {
        if (preg_match('/https?:\/\/|www\.|\b[a-z0-9-]+\.(com|net|org|id|gg|io|xyz|me|co|link|site|online|store)\b/i', $body)) {
            return 'Berisi link';
        }

        $normalizedBody = mb_strtolower($body);

        foreach ($bannedWords as $word) {
            $word = mb_strtolower(trim($word));

            if ($word !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u', $normalizedBody)) {
                return 'Kata terlarang: '.$word;
            }
        }

        return null;
    }
}
