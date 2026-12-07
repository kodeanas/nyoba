<?php

namespace App\Http\Controllers\Admin;

use App\GalleryMediaType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\GalleryPostRequest;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Models\Server;
use App\Services\WebpImageStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Postingan gallery server aktif: upload foto (otomatis WebP), link video YouTube, album, jadwal terbit, dan batas waktu komentar.
 */
class GalleryPostController extends Controller
{
    public function __construct(private WebpImageStore $imageStore) {}

    public function index(Request $request): View
    {
        $server = $this->currentServer($request);
        $status = in_array($request->query('status'), ['published', 'scheduled', 'draft'], true) ? $request->query('status') : null;
        $albums = $server->galleryAlbums()->ordered()->get();
        $albumId = $albums->firstWhere('id', (int) $request->query('album'))?->id;
        $search = (string) $request->string('cari')->trim();

        $posts = $server->galleryPosts()
            ->when($status === 'published', fn (Builder $query) => $query->published())
            ->when($status === 'scheduled', fn (Builder $query) => $query->where('published_at', '>', now()))
            ->when($status === 'draft', fn (Builder $query) => $query->whereNull('published_at'))
            ->when($albumId, fn (Builder $query, int $albumId) => $query->where('gallery_album_id', $albumId))
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->whereLike('caption', "%{$search}%")->orWhereLike('builder_name', "%{$search}%"),
            ))
            ->with(['cover', 'album'])
            ->withCount(['media', 'likes', 'comments'])
            ->orderByDesc('is_pinned')
            ->orderByRaw('published_at is null desc')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(24)
            ->withQueryString();

        return view('admin.gallery.index', [
            'posts' => $posts,
            'albums' => $albums,
            'status' => $status,
            'albumId' => $albumId,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.gallery.create', [
            'post' => new GalleryPost(['is_pinned' => false]),
            'albums' => $this->currentServer($request)->galleryAlbums()->ordered()->get(),
        ]);
    }

    public function store(GalleryPostRequest $request): RedirectResponse
    {
        $server = $this->currentServer($request);

        $post = DB::transaction(function () use ($request, $server): GalleryPost {
            $post = $server->galleryPosts()->create($this->postAttributes($request, null));
            $this->addNewMedia($request, $post);

            return $post;
        });

        return redirect()->route('admin.gallery.index')->with('status', "Postingan gallery #{$post->id} berhasil disimpan.");
    }

    public function edit(Request $request, GalleryPost $galleryPost): View
    {
        $this->ensureBelongsToCurrentServer($request, $galleryPost);

        return view('admin.gallery.edit', [
            'post' => $galleryPost->load('media'),
            'albums' => $this->currentServer($request)->galleryAlbums()->ordered()->get(),
        ]);
    }

    public function update(GalleryPostRequest $request, GalleryPost $galleryPost): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $galleryPost);

        $removedMedia = DB::transaction(function () use ($request, $galleryPost) {
            $galleryPost->update($this->postAttributes($request, $galleryPost));

            $changes = collect($request->validated('media', []));
            $removedMedia = $galleryPost->media()->whereIn('id', $changes->filter(fn (array $media): bool => $media['remove'])->keys())->get();
            $galleryPost->media()->whereKey($removedMedia->modelKeys())->delete();

            foreach ($galleryPost->media()->get() as $media) {
                $sortOrder = $changes->get($media->id)['sort_order'] ?? null;

                if ($sortOrder !== null && (int) $sortOrder !== $media->sort_order) {
                    $media->update(['sort_order' => (int) $sortOrder]);
                }
            }

            $this->addNewMedia($request, $galleryPost);

            return $removedMedia;
        });

        $removedMedia->each(fn (GalleryMedia $media) => $media->deleteFiles());

        return redirect()->route('admin.gallery.index')->with('status', "Postingan gallery #{$galleryPost->id} berhasil diperbarui.");
    }

    public function destroy(Request $request, GalleryPost $galleryPost): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $galleryPost);

        $media = $galleryPost->media()->get();
        $galleryPost->likes()->delete();
        $galleryPost->delete();
        $media->each(fn (GalleryMedia $media) => $media->deleteFiles());

        return redirect()->route('admin.gallery.index')->with('status', "Postingan gallery #{$galleryPost->id} berhasil dihapus.");
    }

    /**
     * Foto baru dikompres ke WebP lalu ditaruh setelah media yang sudah ada, disusul video YouTube.
     */
    private function addNewMedia(GalleryPostRequest $request, GalleryPost $post): void
    {
        $nextOrder = (int) $post->media()->max('sort_order') + ($post->media()->exists() ? 1 : 0);

        foreach ($request->file('images', []) as $image) {
            $post->media()->create([
                'type' => GalleryMediaType::Image,
                ...$this->imageStore->store($image, GalleryPost::IMAGE_DIRECTORY),
                'sort_order' => $nextOrder++,
            ]);
        }

        foreach ($request->youtubeIds() as $youtubeId) {
            $post->media()->create(['type' => GalleryMediaType::Youtube, 'youtube_id' => $youtubeId, 'sort_order' => $nextOrder++]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function postAttributes(GalleryPostRequest $request, ?GalleryPost $post): array
    {
        return [
            'gallery_album_id' => $request->validated('gallery_album_id'),
            'caption' => trim($request->validated('caption')),
            'builder_name' => $request->validated('builder_name'),
            'is_pinned' => $request->validated('is_pinned'),
            'published_at' => $request->validated('status') === 'publish'
                ? ($request->validated('published_at') ?? $post?->published_at ?? now())
                : null,
            'comments_close_at' => match ($request->validated('comments_mode')) {
                'until' => $request->validated('comments_close_at'),
                'closed' => $post?->commentsMode() === 'closed' ? $post->comments_close_at : now(),
                default => null,
            },
        ];
    }

    private function currentServer(Request $request): Server
    {
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        abort_unless($server instanceof Server, 404, 'Belum ada server. Jalankan seeder server terlebih dahulu.');

        return $server;
    }

    private function ensureBelongsToCurrentServer(Request $request, GalleryPost $galleryPost): void
    {
        abort_unless($galleryPost->server_id === $this->currentServer($request)->id, 404);
    }
}
