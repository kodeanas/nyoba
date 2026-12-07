<?php

namespace App\Http\Controllers\Admin;

use App\CommentBlockType;
use App\CommentStatus;
use App\Http\Controllers\Controller;
use App\Models\CommentBlock;
use App\Models\GalleryComment;
use App\Models\NewsComment;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Moderasi komentar berita: setujui, sembunyikan, hapus, balas sebagai staff, dan blokir nickname / IP.
 */
class CommentController extends Controller
{
    /** Tab yang tersedia: status komentar + daftar blokir. */
    private const TABS = ['pending', 'visible', 'hidden', 'blocked'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'pending';
        $search = (string) $request->string('cari')->trim();

        $statusCounts = NewsComment::query()
            ->where('is_staff', false)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.comments.index', [
            'source' => 'news',
            'tab' => $tab,
            'search' => $search,
            'statusCounts' => $statusCounts,
            'pendingCounts' => [
                'news' => $statusCounts[CommentStatus::Pending->value] ?? 0,
                'gallery' => GalleryComment::query()->where('is_staff', false)->where('status', CommentStatus::Pending)->count(),
            ],
            'blockCount' => CommentBlock::query()->count(),
            'comments' => $tab === 'blocked' ? null : NewsComment::query()
                ->where('is_staff', false)
                ->where('status', CommentStatus::from($tab))
                ->when($search !== '', fn (Builder $query) => $query->where(
                    fn (Builder $query) => $query->whereLike('author_name', "%{$search}%")->orWhereLike('body', "%{$search}%"),
                ))
                ->with(['post:id,title,slug', 'replies' => fn ($replies) => $replies->oldest()])
                ->withCount(['reports', 'likes'])
                ->latest()
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'blocks' => $tab === 'blocked' ? CommentBlock::query()->latest()->paginate(20) : null,
            'staffNicknames' => Setting::list(Setting::STAFF_NICKNAMES),
        ]);
    }

    public function approve(NewsComment $newsComment): RedirectResponse
    {
        $newsComment->update(['status' => CommentStatus::Visible, 'held_reason' => null]);
        $newsComment->reports()->delete();

        return back()->with('status', "Komentar {$newsComment->author_name} disetujui dan sekarang tampil.");
    }

    public function hide(NewsComment $newsComment): RedirectResponse
    {
        $newsComment->update(['status' => CommentStatus::Hidden]);

        return back()->with('status', "Komentar {$newsComment->author_name} disembunyikan.");
    }

    public function destroy(NewsComment $newsComment): RedirectResponse
    {
        $newsComment->replies->each(fn (NewsComment $reply) => $reply->likes()->delete());
        $newsComment->likes()->delete();
        $newsComment->delete();

        return back()->with('status', 'Komentar berhasil dihapus.');
    }

    /**
     * Balas komentar sebagai staff. Balasan langsung tampil dengan label Staff.
     */
    public function reply(Request $request, NewsComment $newsComment): RedirectResponse
    {
        $validated = $request->validateWithBag('reply'.$newsComment->id, [
            'body' => ['required', 'string', 'max:1000'],
            'author_name' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{3,16}$/'],
        ], ['author_name.regex' => 'Nickname staff harus 3–16 huruf, angka, atau _.'], ['body' => 'balasan', 'author_name' => 'nickname staff']);

        $parent = $newsComment->parent ?? $newsComment;

        $parent->replies()->create([
            'news_post_id' => $parent->news_post_id,
            'author_name' => $validated['author_name'],
            'is_staff' => true,
            'body' => trim($validated['body']),
            'status' => CommentStatus::Visible,
        ]);

        return back()->with('status', "Balasan untuk {$parent->author_name} terkirim.");
    }

    /**
     * Blokir nickname atau IP penulis komentar, opsional sekalian menyembunyikan semua komentarnya.
     */
    public function block(Request $request, NewsComment $newsComment): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::enum(CommentBlockType::class)],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $type = CommentBlockType::from($validated['type']);
        $value = $type === CommentBlockType::Nickname ? mb_strtolower($newsComment->author_name) : $newsComment->ip_hash;

        if ($value === null) {
            return back()->with('error', 'IP komentar ini tidak tercatat, blokir nickname saja.');
        }

        CommentBlock::query()->updateOrCreate(
            ['type' => $type, 'value' => $value],
            ['label' => $type === CommentBlockType::Nickname ? $newsComment->author_name : 'IP '.$newsComment->author_name, 'reason' => $validated['reason'] ?? null],
        );

        if ($request->boolean('hide_existing')) {
            NewsComment::query()
                ->where('is_staff', false)
                ->where($type === CommentBlockType::Nickname ? 'author_name' : 'ip_hash', $type === CommentBlockType::Nickname ? $newsComment->author_name : $value)
                ->update(['status' => CommentStatus::Hidden]);
        }

        return back()->with('status', "{$type->label()} {$newsComment->author_name} diblokir dari komentar.");
    }

    public function unblock(CommentBlock $commentBlock): RedirectResponse
    {
        $commentBlock->delete();

        return back()->with('status', "Blokir {$commentBlock->label} dibuka.");
    }
}
