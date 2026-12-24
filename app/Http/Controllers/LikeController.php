<?php

namespace App\Http\Controllers;

use App\CommentStatus;
use App\Models\GalleryPost;
use App\Models\NewsComment;
use App\Models\NewsPost;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Like / batal like berita, komentar berita, dan postingan gallery. 1 akun (nickname) = 1 like per item.
 * Tanpa JS form biasa (kembali ke halaman); dengan JS dibalas JSON supaya tidak reload.
 */
class LikeController extends Controller
{
    public function post(Request $request, NewsPost $newsPost): JsonResponse|RedirectResponse
    {
        abort_unless($newsPost->isPublished(), 404);

        return $this->toggle($request, $newsPost, route('server.news.show', $newsPost).'#suka');
    }

    public function comment(Request $request, NewsComment $newsComment): JsonResponse|RedirectResponse
    {
        $newsPost = $newsComment->post;
        abort_unless($newsPost->isPublished() && $newsComment->status === CommentStatus::Visible, 404);

        return $this->toggle($request, $newsComment, route('server.news.show', $newsPost).'#komentar-'.$newsComment->id);
    }

    public function galleryPost(Request $request, GalleryPost $galleryPost): JsonResponse|RedirectResponse
    {
        abort_unless($galleryPost->isPublished() && $galleryPost->server_id === Server::currentOrFail()->id, 404);

        return $this->toggle($request, $galleryPost, route('server.gallery.show', $galleryPost));
    }

    private function toggle(Request $request, NewsPost|NewsComment|GalleryPost $likeable, string $backUrl): JsonResponse|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            $request->session()->put('url.intended', $backUrl);

            return $request->expectsJson()
                ? response()->json(['redirect' => route('server.store')], 401)
                : redirect()->route('server.store');
        }

        $liked = $likeable->toggleLikeBy($player);

        return $request->expectsJson()
            ? response()->json(['liked' => $liked, 'count' => $likeable->likes()->count()])
            : redirect()->to($backUrl);
    }
}
