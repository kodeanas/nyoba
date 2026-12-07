<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\GalleryAlbumRequest;
use App\Models\GalleryAlbum;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Album gallery server aktif (filter di halaman Gallery). Menghapus album tidak menghapus postingannya.
 */
class GalleryAlbumController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.gallery.albums', [
            'albums' => $this->currentServer($request)->galleryAlbums()->ordered()->withCount('posts')->get(),
        ]);
    }

    public function store(GalleryAlbumRequest $request): RedirectResponse
    {
        $server = $this->currentServer($request);
        $album = $server->galleryAlbums()->create([
            ...$request->safe()->only(['name', 'slug']),
            'sort_order' => $request->validated('sort_order') ?? ((int) $server->galleryAlbums()->max('sort_order') + 1),
        ]);

        return redirect()->route('admin.gallery-albums.index')->with('status', "Album {$album->name} ditambahkan.");
    }

    public function update(GalleryAlbumRequest $request, GalleryAlbum $galleryAlbum): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $galleryAlbum);

        $galleryAlbum->update([
            ...$request->safe()->only(['name', 'slug']),
            'sort_order' => $request->validated('sort_order') ?? $galleryAlbum->sort_order,
        ]);

        return redirect()->route('admin.gallery-albums.index')->with('status', "Album {$galleryAlbum->name} diperbarui.");
    }

    public function destroy(Request $request, GalleryAlbum $galleryAlbum): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $galleryAlbum);

        $galleryAlbum->delete();

        return redirect()->route('admin.gallery-albums.index')->with('status', "Album {$galleryAlbum->name} dihapus. Postingannya tetap ada tanpa album.");
    }

    private function currentServer(Request $request): Server
    {
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        abort_unless($server instanceof Server, 404, 'Belum ada server. Jalankan seeder server terlebih dahulu.');

        return $server;
    }

    private function ensureBelongsToCurrentServer(Request $request, GalleryAlbum $galleryAlbum): void
    {
        abort_unless($galleryAlbum->server_id === $this->currentServer($request)->id, 404);
    }
}
