<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\VoteSiteRequest;
use App\Models\Product;
use App\Models\Server;
use App\Models\VoteSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Situs vote server yang sedang dikelola. Tampil di halaman Vote, kotak Vote Party beranda, dan footer.
 */
class VoteSiteController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.vote-sites.index', [
            'voteSites' => $this->currentServer($request)->voteSites()->ordered()->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.vote-sites.create', [
            'voteSite' => new VoteSite([
                'cooldown_hours' => 24,
                'sort_order' => (int) $this->currentServer($request)->voteSites()->max('sort_order') + 1,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(VoteSiteRequest $request): RedirectResponse
    {
        $voteSite = $this->currentServer($request)->voteSites()->create($this->voteSiteAttributes($request, null));

        return redirect()->route('admin.vote-sites.index')
            ->with('status', "Situs vote {$voteSite->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, VoteSite $voteSite): View
    {
        $this->ensureBelongsToCurrentServer($request, $voteSite);

        return view('admin.vote-sites.edit', ['voteSite' => $voteSite]);
    }

    public function update(VoteSiteRequest $request, VoteSite $voteSite): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $voteSite);

        $voteSite->update($this->voteSiteAttributes($request, $voteSite));

        return redirect()->route('admin.vote-sites.index')
            ->with('status', "Situs vote {$voteSite->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, VoteSite $voteSite): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $voteSite);

        $voteSite->delete();
        $this->deleteUploadedLogo($voteSite->logo_path);

        return redirect()->route('admin.vote-sites.index')
            ->with('status', "Situs vote {$voteSite->name} berhasil dihapus.");
    }

    /**
     * Data tervalidasi + path logo: upload baru menggantikan yang lama, centang "hapus" mengosongkan.
     *
     * @return array<string, mixed>
     */
    private function voteSiteAttributes(VoteSiteRequest $request, ?VoteSite $voteSite): array
    {
        $attributes = $request->safe()->except(['logo', 'remove_logo']);
        $previousPath = $voteSite?->logo_path;
        $uploadedLogo = $request->file('logo');

        if ($uploadedLogo !== null) {
            $this->deleteUploadedLogo($previousPath);
            $attributes['logo_path'] = $uploadedLogo->store(VoteSite::IMAGE_DIRECTORY, 'public');
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteUploadedLogo($previousPath);
            $attributes['logo_path'] = null;
        }

        return $attributes;
    }

    private function deleteUploadedLogo(?string $path): void
    {
        if (is_string($path) && ! Product::isBundledImage($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    private function currentServer(Request $request): Server
    {
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        abort_unless($server instanceof Server, 404, 'Belum ada server. Jalankan seeder server terlebih dahulu.');

        return $server;
    }

    private function ensureBelongsToCurrentServer(Request $request, VoteSite $voteSite): void
    {
        abort_unless($voteSite->server_id === $this->currentServer($request)->id, 404);
    }
}
