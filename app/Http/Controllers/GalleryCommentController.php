<?php

namespace App\Http\Controllers;

use App\CommentStatus;
use App\Http\Requests\StoreGalleryCommentRequest;
use App\Models\CommentBlock;
use App\Models\GalleryComment;
use App\Models\GalleryPost;
use App\Models\NewsComment;
use App\Models\Player;
use App\Models\Server;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Komentar & balasan pemain di gallery. Login cuma pakai nickname, jadi dijaga berlapis: maks 3 komentar per 3 menit per IP,
 * tolak komentar kembar, nickname staff dilindungi, blokir, link / kata terlarang ditahan, dan jebakan bot (di request).
 * Dengan JS dibalas JSON (pop up di halaman), tanpa JS kembali ke postingan.
 */
class GalleryCommentController extends Controller
{
    /** Batas komentar per IP: [jumlah maksimal, jendela waktu dalam detik]. */
    public const RATE_LIMIT = [3, 180];

    /** Komentar dengan teks yang sama dari orang yang sama dalam rentang ini ditolak. */
    private const DUPLICATE_WINDOW_MINUTES = 10;

    public function store(StoreGalleryCommentRequest $request, GalleryPost $galleryPost): JsonResponse|RedirectResponse
    {
        abort_unless($galleryPost->isPublished() && $galleryPost->server_id === Server::currentOrFail()->id, 404);

        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return $this->redirectToNicknameGate($request, $galleryPost);
        }

        $ipHash = NewsComment::hashIp($request->ip());
        $body = $request->validated('body');
        $parent = $this->parentComment($galleryPost, $request->validated('parent_id'));
        $rejection = $this->rejectionReason($galleryPost, $player, $ipHash, $body);

        if ($rejection !== null) {
            return $request->expectsJson()
                ? response()->json(['message' => $rejection], 422)
                : redirect()->route('server.gallery.show', $galleryPost)->withErrors(['body' => $rejection])->withInput();
        }

        $holdReason = NewsComment::holdReasonFor($body, Setting::list(Setting::BANNED_WORDS));

        $comment = $galleryPost->comments()->create([
            'parent_id' => $parent?->id,
            'player_id' => $player->id,
            'author_name' => $player->name,
            'body' => $body,
            'status' => $holdReason ? CommentStatus::Pending : CommentStatus::Visible,
            'held_reason' => $holdReason,
            'ip_hash' => $ipHash,
        ]);

        [, $seconds] = self::RATE_LIMIT;
        RateLimiter::hit($this->rateLimitKey($ipHash, $player), $seconds);

        $message = $holdReason
            ? 'Komentarmu sedang ditinjau admin dan akan tampil setelah disetujui.'
            : 'Komentarmu sudah terkirim.';

        if (! $request->expectsJson()) {
            return redirect()->route('server.gallery.show', $galleryPost)->with('status', $message);
        }

        return response()->json([
            'message' => $message,
            'held' => $holdReason !== null,
            'parent_id' => $parent?->id,
            'html' => $holdReason ? null : view('gallery.comment', ['comment' => $comment, 'isReply' => $parent !== null])->render(),
        ]);
    }

    /**
     * Buka form nickname (di halaman store), lalu kembali ke postingan ini.
     */
    public function signIn(Request $request, GalleryPost $galleryPost): RedirectResponse
    {
        abort_unless($galleryPost->isPublished() && $galleryPost->server_id === Server::currentOrFail()->id, 404);

        return $this->redirectToNicknameGate($request, $galleryPost);
    }

    /**
     * Balasan selalu menempel ke komentar utama (1 tingkat). Komentar yang tidak tampil / beda postingan diabaikan.
     */
    private function parentComment(GalleryPost $galleryPost, mixed $parentId): ?GalleryComment
    {
        if ($parentId === null) {
            return null;
        }

        $parent = $galleryPost->visibleComments()->find($parentId);

        return $parent?->parent_id ? $parent->parent : $parent;
    }

    private function rejectionReason(GalleryPost $galleryPost, Player $player, ?string $ipHash, string $body): ?string
    {
        if (! $galleryPost->commentsAreOpen()) {
            return 'Komentar untuk postingan ini sudah ditutup.';
        }

        $staffNicknames = array_map('mb_strtolower', Setting::list(Setting::STAFF_NICKNAMES));

        if (in_array(mb_strtolower($player->name), $staffNicknames, true)) {
            return 'Nickname ini milik staff dan tidak bisa dipakai untuk berkomentar di website.';
        }

        if (CommentBlock::isBlocked($player->name, $ipHash)) {
            return 'Kamu tidak bisa berkomentar. Hubungi admin bila menurutmu ini keliru.';
        }

        [$maxAttempts] = self::RATE_LIMIT;
        $key = $this->rateLimitKey($ipHash, $player);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            return 'Kamu sudah mengirim '.$maxAttempts.' komentar. Coba lagi dalam '.($seconds < 60 ? "{$seconds} detik" : (int) ceil($seconds / 60).' menit').'.';
        }

        $isDuplicate = GalleryComment::query()
            ->where('body', $body)
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->where(fn ($query) => $query->where('player_id', $player->id)->when($ipHash, fn ($query) => $query->orWhere('ip_hash', $ipHash)))
            ->exists();

        return $isDuplicate ? 'Kamu baru saja mengirim komentar yang sama.' : null;
    }

    /**
     * Batas dihitung per IP. Bila IP tidak terbaca, dihitung per nickname.
     */
    private function rateLimitKey(?string $ipHash, Player $player): string
    {
        return 'gallery-comment:'.($ipHash ? 'ip:'.$ipHash : 'nick:'.mb_strtolower($player->name));
    }

    private function redirectToNicknameGate(Request $request, GalleryPost $galleryPost): JsonResponse|RedirectResponse
    {
        $request->session()->put('url.intended', route('server.gallery.show', $galleryPost));

        return $request->expectsJson()
            ? response()->json(['redirect' => route('server.store')], 401)
            : redirect()->route('server.store');
    }
}
