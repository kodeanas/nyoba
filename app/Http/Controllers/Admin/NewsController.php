<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\NewsPostRequest;
use App\Models\NewsPost;
use App\Models\Product;
use App\Models\Setting;
use App\NewsTag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Berita & pengumuman (global, tidak terikat pemilih server).
 */
class NewsController extends Controller
{
    /** Folder gambar yang disisipkan di isi berita. */
    private const CONTENT_IMAGE_DIRECTORY = NewsPost::IMAGE_DIRECTORY.'/content';

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['published', 'scheduled', 'draft'], true) ? $request->query('status') : null;

        $posts = NewsPost::query()
            ->when($status === 'published', fn (Builder $query) => $query->published())
            ->when($status === 'scheduled', fn (Builder $query) => $query->where('published_at', '>', now()))
            ->when($status === 'draft', fn (Builder $query) => $query->whereNull('published_at'))
            ->when($request->filled('cari'), fn (Builder $query) => $query->whereLike('title', '%'.$request->string('cari')->trim().'%'))
            ->withCount(['comments', 'likes'])
            ->orderByDesc('is_pinned')
            ->orderByRaw('published_at is null desc')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.news.index', [
            'posts' => $posts,
            'status' => $status,
            'search' => (string) $request->string('cari')->trim(),
        ]);
    }

    public function create(): View
    {
        return view('admin.news.create', [
            'post' => new NewsPost([
                'tag' => NewsTag::Update,
                'author_name' => Setting::list(Setting::STAFF_NICKNAMES)[0] ?? '',
                'comments_enabled' => true,
                'body' => '',
            ]),
        ]);
    }

    public function store(NewsPostRequest $request): RedirectResponse
    {
        $post = NewsPost::query()->create($this->postAttributes($request, null));

        return redirect()->route('admin.news.index')->with('status', "Berita {$post->title} berhasil disimpan.");
    }

    public function edit(NewsPost $newsPost): View
    {
        return view('admin.news.edit', ['post' => $newsPost]);
    }

    public function update(NewsPostRequest $request, NewsPost $newsPost): RedirectResponse
    {
        $newsPost->update($this->postAttributes($request, $newsPost));

        return redirect()->route('admin.news.index')->with('status', "Berita {$newsPost->title} berhasil diperbarui.");
    }

    public function destroy(NewsPost $newsPost): RedirectResponse
    {
        $newsPost->likes()->delete();
        $newsPost->delete();
        $this->deleteUploadedImage($newsPost->cover_path);

        return redirect()->route('admin.news.index')->with('status', "Berita {$newsPost->title} berhasil dihapus.");
    }

    /**
     * Upload gambar untuk disisipkan ke isi berita (tombol Gambar di editor). Mengembalikan URL-nya.
     */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048']], [], ['image' => 'gambar']);

        $path = $request->file('image')->store(self::CONTENT_IMAGE_DIRECTORY, 'public');

        return response()->json(['url' => asset('storage/'.$path)]);
    }

    /**
     * Preview isi berita (Markdown → HTML) untuk tab Preview di editor.
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate(['body' => ['nullable', 'string', 'max:20000']]);

        return response()->json(['html' => NewsPost::renderMarkdown((string) $request->input('body'))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function postAttributes(NewsPostRequest $request, ?NewsPost $post): array
    {
        $attributes = $request->safe()->except(['cover', 'remove_cover', 'status', 'published_at']);
        $attributes['excerpt'] = NewsPost::excerptFrom($attributes['body']);
        $attributes['published_at'] = $request->validated('status') === 'publish'
            ? ($request->validated('published_at') ?? $post?->published_at ?? now())
            : null;

        $uploadedCover = $request->file('cover');

        if ($uploadedCover !== null) {
            $this->deleteUploadedImage($post?->cover_path);
            $attributes['cover_path'] = $uploadedCover->store(NewsPost::IMAGE_DIRECTORY, 'public');
        } elseif ($request->boolean('remove_cover')) {
            $this->deleteUploadedImage($post?->cover_path);
            $attributes['cover_path'] = null;
        }

        return $attributes;
    }

    private function deleteUploadedImage(?string $path): void
    {
        if (is_string($path) && ! Product::isBundledImage($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
