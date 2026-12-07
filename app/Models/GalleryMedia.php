<?php

namespace App\Models;

use App\GalleryMediaType;
use Database\Factories\GalleryMediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Satu foto (WebP + thumbnail) atau video YouTube di dalam postingan gallery.
 */
#[Fillable(['gallery_post_id', 'type', 'path', 'thumbnail_path', 'youtube_id', 'sort_order'])]
class GalleryMedia extends Model
{
    /** @use HasFactory<GalleryMediaFactory> */
    use HasFactory;

    protected $table = 'gallery_media';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GalleryMediaType::class,
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GalleryPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(GalleryPost::class, 'gallery_post_id');
    }

    public function isVideo(): bool
    {
        return $this->type === GalleryMediaType::Youtube;
    }

    /**
     * Gambar ukuran penuh (foto) atau thumbnail besar YouTube (video).
     */
    public function imageUrl(): string
    {
        return $this->isVideo()
            ? "https://i.ytimg.com/vi/{$this->youtube_id}/hqdefault.jpg"
            : asset('storage/'.$this->path);
    }

    /**
     * Gambar kecil untuk kotak grid.
     */
    public function thumbnailUrl(): string
    {
        return $this->isVideo() || $this->thumbnail_path === null ? $this->imageUrl() : asset('storage/'.$this->thumbnail_path);
    }

    /**
     * Hapus file foto dari disk (dipanggil sebelum record dihapus).
     */
    public function deleteFiles(): void
    {
        Storage::disk('public')->delete(array_filter([$this->path, $this->thumbnail_path]));
    }

    /**
     * Ambil ID video dari link YouTube (youtube.com/watch?v=, youtu.be/, shorts/, embed/) atau ID polos. Null bila tidak valid.
     */
    public static function youtubeIdFrom(string $link): ?string
    {
        $link = trim($link);

        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $link)) {
            return $link;
        }

        $pattern = '~^(?:https?://)?(?:www\.|m\.|music\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?:[?&#/].*)?$~i';

        return preg_match($pattern, $link, $matches) ? $matches[1] : null;
    }
}
