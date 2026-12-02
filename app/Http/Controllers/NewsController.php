<?php

namespace App\Http\Controllers;

use App\CommentStatus;
use App\Http\Requests\StoreNewsCommentRequest;
use App\Models\NewsComment;
use App\Models\NewsPost;
use App\NewsTag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman berita publik (berlaku untuk semua server).
 */
class NewsController extends Controller
{
    public function index(Request $request): View
    {
        $selectedTag = NewsTag::tryFrom((string) $request->query('tag'));

        return view('news.index', [
            'posts' => NewsPost::query()
                ->forReaders()
                ->when($selectedTag, fn (Builder $query) => $query->where('tag', $selectedTag))
                ->withCount(['visibleComments', 'likes'])
                ->paginate(9)
                ->withQueryString(),
            'selectedTag' => $selectedTag,
        ]);
    }

    public function show(Request $request, NewsPost $newsPost): View
    {
        abort_unless($newsPost->isPublished(), 404);

        $newsPost->registerView($request->ip().'|'.$request->userAgent());

        $player = StoreAccessController::currentPlayer($request);

        $newsPost->loadCount(['likes', 'visibleComments'])
            ->loadExists(['likes as liked_by_player' => fn (Builder $likes) => $likes->where('player_id', $player?->id ?? 0)]);

        $comments = $newsPost->comments()
            ->whereNull('parent_id')
            ->where('status', CommentStatus::Visible)
            ->withLikeState($player)
            ->with(['replies' => fn (HasMany $replies) => $replies->visible()->withLikeState($player)->oldest()])
            ->latest()
            ->latest('id')
            ->paginate(20, pageName: 'komentar')
            ->withQueryString()
            ->fragment('komentar');

        return view('news.show', [
            'post' => $newsPost,
            'player' => $player,
            'comments' => $comments,
            'formToken' => StoreNewsCommentRequest::formToken(),
            'maxCommentLength' => NewsComment::MAX_LENGTH,
            'morePosts' => NewsPost::query()->forReaders()->whereKeyNot($newsPost->id)->limit(3)->get(),
        ]);
    }
}
