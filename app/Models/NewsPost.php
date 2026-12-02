<?php

namespace App\Models;

use App\CommentStatus;
use App\Models\Concerns\Likeable;
use App\NewsTag;
use Database\Factories\NewsPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Berita / pengumuman (berlaku untuk semua server). Isi ditulis dalam Markdown.
 */
#[Fillable([
    'title', 'slug', 'tag', 'cover_path', 'excerpt', 'body', 'author_name',
    'is_pinned', 'comments_enabled', 'views_count', 'published_at',
])]
class NewsPost extends Model
{
    /** @use HasFactory<NewsPostFactory> */
    use HasFactory;

    use Likeable;

    public const IMAGE_DIRECTORY = 'news';

    /** Rasio gambar sampul dan ukuran yang disarankan. */
    public const COVER_RATIO = '16:9';

    public const COVER_RECOMMENDED_SIZE = '1280 × 720 px';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tag' => NewsTag::class,
            'is_pinned' => 'boolean',
            'comments_enabled' => 'boolean',
            'views_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<NewsComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(NewsComment::class);
    }

    /**
     * @return HasMany<NewsComment, $this>
     */
    public function visibleComments(): HasMany
    {
        return $this->comments()->where('status', CommentStatus::Visible);
    }

    /**
     * Sudah terbit (bukan draft, bukan terjadwal).
     *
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
    public function scopeForReaders(Builder $query): void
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

    /**
     * Isi berita sebagai HTML aman: HTML mentah dibuang dan link berbahaya (javascript: dll.) dinonaktifkan.
     */
    public function bodyHtml(): HtmlString
    {
        return new HtmlString(self::renderMarkdown($this->body));
    }

    public static function renderMarkdown(string $markdown): string
    {
        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);
    }

    /**
     * Ringkasan teks polos dari isi Markdown, untuk kartu berita.
     */
    public static function excerptFrom(string $markdown, int $limit = 200): string
    {
        $text = html_entity_decode(strip_tags(self::renderMarkdown($markdown)), ENT_QUOTES | ENT_HTML5);

        return Str::limit(Str::squish($text), $limit);
    }

    public function coverUrl(): ?string
    {
        if (! is_string($this->cover_path) || $this->cover_path === '') {
            return null;
        }

        return Product::isBundledImage($this->cover_path) ? asset($this->cover_path) : asset('storage/'.$this->cover_path);
    }

    /**
     * Hitung kunjungan: satu pengunjung (IP + browser) dihitung sekali per hari, jadi refresh tidak menambah angka.
     */
    public function registerView(string $visitorKey): void
    {
        $cacheKey = 'news-view:'.$this->id.':'.hash('sha256', $visitorKey).':'.now()->toDateString();

        if (Cache::add($cacheKey, true, now()->endOfDay())) {
            $this->increment('views_count');
        }
    }
}
