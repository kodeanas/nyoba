<?php

namespace App\Http\Controllers\Admin;

use App\BannerTone;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\PromoBannerRequest;
use App\Models\Product;
use App\Models\PromoBanner;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Banner promo carousel beranda milik server yang sedang dikelola di panel admin.
 */
class PromoBannerController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.promo-banners.index', [
            'banners' => $this->currentServer($request)->promoBanners()->ordered()->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $server = $this->currentServer($request);

        return view('admin.promo-banners.create', [
            'banner' => new PromoBanner([
                'badge_tone' => BannerTone::Red,
                'badge_icon' => 'zap',
                'tone' => BannerTone::Gold,
                'sort_order' => (int) $server->promoBanners()->max('sort_order') + 1,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(PromoBannerRequest $request): RedirectResponse
    {
        $banner = $this->currentServer($request)->promoBanners()->create($this->bannerAttributes($request, null));

        return redirect()->route('admin.promo-banners.index')
            ->with('status', "Banner {$banner->title} berhasil ditambahkan.");
    }

    public function edit(Request $request, PromoBanner $promoBanner): View
    {
        $this->ensureBelongsToCurrentServer($request, $promoBanner);

        return view('admin.promo-banners.edit', ['banner' => $promoBanner]);
    }

    public function update(PromoBannerRequest $request, PromoBanner $promoBanner): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $promoBanner);

        $promoBanner->update($this->bannerAttributes($request, $promoBanner));

        return redirect()->route('admin.promo-banners.index')
            ->with('status', "Banner {$promoBanner->title} berhasil diperbarui.");
    }

    public function destroy(Request $request, PromoBanner $promoBanner): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $promoBanner);

        $promoBanner->delete();
        $this->deleteUploadedImage($promoBanner->image_path);

        return redirect()->route('admin.promo-banners.index')
            ->with('status', "Banner {$promoBanner->title} berhasil dihapus.");
    }

    /**
     * Data tervalidasi + path gambar: upload baru menggantikan yang lama, centang "hapus" mengosongkan,
     * selain itu gambar lama tetap dipakai.
     *
     * @return array<string, mixed>
     */
    private function bannerAttributes(PromoBannerRequest $request, ?PromoBanner $banner): array
    {
        $attributes = $request->safe()->except(['image', 'remove_image']);
        $previousPath = $banner?->image_path;
        $uploadedImage = $request->file('image');

        if ($uploadedImage !== null) {
            $this->deleteUploadedImage($previousPath);
            $attributes['image_path'] = $uploadedImage->store(PromoBanner::IMAGE_DIRECTORY, 'public');
        } elseif ($request->boolean('remove_image')) {
            $this->deleteUploadedImage($previousPath);
            $attributes['image_path'] = null;
        }

        return $attributes;
    }

    /**
     * Hapus file hasil upload. Aset bawaan (images/...) diabaikan.
     */
    private function deleteUploadedImage(?string $path): void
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

    private function ensureBelongsToCurrentServer(Request $request, PromoBanner $promoBanner): void
    {
        abort_unless($promoBanner->server_id === $this->currentServer($request)->id, 404);
    }
}
