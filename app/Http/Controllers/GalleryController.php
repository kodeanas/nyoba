<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreNewsCommentRequest;
use App\Models\GalleryAlbum;
use App\Models\GalleryComment;
use App\Models\GalleryPost;
use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Gallery EvertaleMC gaya profil Instagram: grid postingan (filter album) dan postingan terbuka di pop up.
 * Detail postingan dimuat saat kotaknya diklik (?partial=1), dan setiap postingan punya link sendiri untuk dibagikan.
 */
class GalleryController extends Controller
{
    public function index(Request $request): View
    {
        return view('gallery.index', $this->gridData($request, $this->server()));
    }

    public function show(Request $request, GalleryPost $galleryPost): View
    {
        $server = $this->server();
        abort_unless($galleryPost->server_id === $server->id && $galleryPost->isPublished(), 404);

        $dialogData = $this->dialogData($request, $galleryPost);

        if ($request->boolean('partial')) {
            return view('gallery.post-dialog', $dialogData);
        }

        return view('gallery.index', [...$this->gridData($request, $server), 'openPost' => $dialogData]);
    }

    /**
     * @return array<string, mixed>
     */
    private function gridData(Request $request, Server $server): array
    {
        $albums = $server->galleryAlbums()->ordered()->get();
        $selectedAlbum = $albums->firstWhere('slug', $request->query('album'));

        return [
            'server' => $server,
            'albums' => $albums,
            'selectedAlbum' => $selectedAlbum,
            'postCount' => $server->galleryPosts()->published()->count(),
            'posts' => $server->galleryPosts()
                ->forVisitors()
                ->when($selectedAlbum, fn (Builder $query, GalleryAlbum $album) => $query->where('gallery_album_id', $album->id))
                ->with('cover')
                ->withCount(['likes', 'media', 'visibleComments'])
                ->paginate(GalleryPost::PER_PAGE)
                ->withQueryString(),
            'openPost' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dialogData(Request $request, GalleryPost $galleryPost): array
    {
        $player = StoreAccessController::currentPlayer($request);

        $galleryPost->load([
            'album',
            'media',
            'visibleComments' => fn (HasMany $comments) => $comments->whereNull('parent_id')->oldest()->oldest('id')
                ->with(['replies' => fn (HasMany $replies) => $replies->visible()->oldest()->oldest('id')]),
        ]);
        $galleryPost->loadCount('likes');
        $galleryPost->setAttribute('liked_by_player', $player !== null && $galleryPost->likes()->where('player_id', $player->id)->exists());

        return [
            'post' => $galleryPost,
            'player' => $player,
            'commentCount' => $galleryPost->visibleComments->sum(fn (GalleryComment $comment): int => 1 + $comment->replies->count()),
            'formToken' => StoreNewsCommentRequest::formToken(),
        ];
    }

    private function server(): Server
    {
        return Server::query()->where('slug', StoreController::SERVER_SLUG)->firstOrFail();
    }
}
