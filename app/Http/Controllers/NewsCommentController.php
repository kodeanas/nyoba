<?php

namespace App\Http\Controllers;

use App\CommentStatus;
use App\Http\Requests\StoreNewsCommentRequest;
use App\Models\CommentBlock;
use App\Models\NewsComment;
use App\Models\NewsPost;
use App\Models\Player;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Komentar & laporan komentar dari pemain. Login cuma pakai nickname, jadi dijaga berlapis:
 * batas per IP dan per nickname, tolak komentar kembar, nickname staff dilindungi, blokir, dan jebakan bot (di request).
 */
class NewsCommentController extends Controller
{
    /**
     * Batas komentar: [jumlah maksimal, jendela waktu dalam detik]. Berlaku per IP dan per nickname.
     *
     * @var list<array{0: int, 1: int}>
     */
    public const RATE_LIMITS = [[1, 60], [5, 3600], [20, 86400]];

    /** Komentar dengan teks yang sama dari orang yang sama dalam rentang ini ditolak. */
    private const DUPLICATE_WINDOW_MINUTES = 10;

    public function store(StoreNewsCommentRequest $request, NewsPost $newsPost): RedirectResponse
    {
        abort_unless($newsPost->isPublished(), 404);

        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return $this->redirectToNicknameGate($request, $newsPost);
        }

        $ipHash = NewsComment::hashIp($request->ip());
        $body = $request->validated('body');
        $rejection = $this->rejectionReason($newsPost, $player, $ipHash, $body);

        if ($rejection !== null) {
            return $this->backToComments($newsPost)->withErrors(['body' => $rejection])->withInput();
        }

        $holdReason = NewsComment::holdReasonFor($body, Setting::list(Setting::BANNED_WORDS));

        $comment = $newsPost->comments()->create([
            'player_id' => $player->id,
            'author_name' => $player->name,
            'body' => $body,
            'status' => $holdReason ? CommentStatus::Pending : CommentStatus::Visible,
            'held_reason' => $holdReason,
            'ip_hash' => $ipHash,
        ]);

        foreach ($this->rateLimitKeys($player, $ipHash) as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        return redirect()->to(route('evertalemc.news.show', $newsPost).($holdReason ? '#komentar' : '#komentar-'.$comment->id))
            ->with('comment_status', $holdReason
                ? 'Komentarmu sedang ditinjau admin dan akan tampil setelah disetujui.'
                : 'Komentarmu sudah terkirim.');
    }

    /**
     * Laporkan komentar. Setelah dilaporkan beberapa pemain berbeda, komentar ditahan sampai ditinjau admin.
     */
    public function report(Request $request, NewsComment $newsComment): RedirectResponse
    {
        $newsPost = $newsComment->post;
        abort_unless($newsPost->isPublished() && $newsComment->status === CommentStatus::Visible && ! $newsComment->is_staff, 404);

        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return $this->redirectToNicknameGate($request, $newsPost);
        }

        if ($newsComment->player_id === $player->id) {
            return $this->backToComments($newsPost)->with('comment_status', 'Kamu tidak bisa melaporkan komentarmu sendiri.');
        }

        $newsComment->reports()->firstOrCreate(['player_id' => $player->id]);

        if ($newsComment->reports()->count() >= NewsComment::REPORTS_TO_HOLD) {
            $newsComment->update(['status' => CommentStatus::Pending, 'held_reason' => 'Dilaporkan '.NewsComment::REPORTS_TO_HOLD.' pemain']);
        }

        return $this->backToComments($newsPost)->with('comment_status', 'Terima kasih, laporanmu sudah kami terima.');
    }

    /**
     * Buka form nickname (di halaman store), lalu kembali ke kolom komentar berita ini.
     */
    public function signIn(Request $request, NewsPost $newsPost): RedirectResponse
    {
        abort_unless($newsPost->isPublished(), 404);

        return $this->redirectToNicknameGate($request, $newsPost);
    }

    private function rejectionReason(NewsPost $newsPost, Player $player, ?string $ipHash, string $body): ?string
    {
        if (! $newsPost->comments_enabled) {
            return 'Komentar untuk berita ini sudah ditutup.';
        }

        $staffNicknames = array_map('mb_strtolower', Setting::list(Setting::STAFF_NICKNAMES));

        if (in_array(mb_strtolower($player->name), $staffNicknames, true)) {
            return 'Nickname ini milik staff dan tidak bisa dipakai untuk berkomentar di website.';
        }

        if (CommentBlock::isBlocked($player->name, $ipHash)) {
            return 'Kamu tidak bisa berkomentar. Hubungi admin bila menurutmu ini keliru.';
        }

        foreach ($this->rateLimitKeys($player, $ipHash) as [$key, $maxAttempts]) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                return 'Terlalu banyak komentar. Coba lagi '.$this->humanWait(RateLimiter::availableIn($key)).'.';
            }
        }

        $isDuplicate = NewsComment::query()
            ->where('body', $body)
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->where(fn ($query) => $query->where('player_id', $player->id)->when($ipHash, fn ($query) => $query->orWhere('ip_hash', $ipHash)))
            ->exists();

        return $isDuplicate ? 'Kamu baru saja mengirim komentar yang sama.' : null;
    }

    /**
     * @return list<array{0: string, 1: int, 2: int}> [key, maksimal, detik]
     */
    private function rateLimitKeys(Player $player, ?string $ipHash): array
    {
        $identities = array_filter(['nick:'.mb_strtolower($player->name), $ipHash ? 'ip:'.$ipHash : null]);
        $keys = [];

        foreach (self::RATE_LIMITS as [$maxAttempts, $seconds]) {
            foreach ($identities as $identity) {
                $keys[] = ["news-comment:{$seconds}:{$identity}", $maxAttempts, $seconds];
            }
        }

        return $keys;
    }

    private function humanWait(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => "dalam {$seconds} detik",
            $seconds < 3600 => 'dalam '.(int) ceil($seconds / 60).' menit',
            default => 'dalam '.(int) ceil($seconds / 3600).' jam',
        };
    }

    private function redirectToNicknameGate(Request $request, NewsPost $newsPost): RedirectResponse
    {
        $request->session()->put('url.intended', route('evertalemc.news.show', $newsPost).'#komentar');

        return redirect()->route('evertalemc.store');
    }

    private function backToComments(NewsPost $newsPost): RedirectResponse
    {
        return redirect()->to(route('evertalemc.news.show', $newsPost).'#komentar');
    }
}
