<?php

namespace App\Http\Controllers;

use App\Services\ServerStatus;
use GdImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Kepala pemain (8×8 + layer topi) dipotong dari tekstur skin di textures.minecraft.net, lalu disimpan
 * di storage publik supaya permintaan berikutnya dilayani sebagai file statis.
 * Hanya menerima ID tekstur (hex), jadi tidak bisa dipakai untuk mengambil URL sembarang.
 */
class PlayerHeadController extends Controller
{
    public const TEXTURE_URL = 'https://textures.minecraft.net/texture/%s';

    public const MAX_SKIN_BYTES = 512 * 1024;

    public function __invoke(string $textureId): Response|RedirectResponse
    {
        $path = ServerStatus::PLAYER_HEAD_DIRECTORY.'/'.$textureId.'.png';
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            $png = $this->renderHead($textureId);

            if ($png === null) {
                return redirect()->to(asset(ServerStatus::DEFAULT_HEAD_PATH));
            }

            $disk->put($path, $png);
        }

        return response($disk->get($path), Response::HTTP_OK, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }

    private function renderHead(string $textureId): ?string
    {
        try {
            $response = Http::timeout(5)->get(sprintf(self::TEXTURE_URL, $textureId));
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful() || strlen($response->body()) > self::MAX_SKIN_BYTES) {
            return null;
        }

        $skin = @imagecreatefromstring($response->body());

        if (! $skin instanceof GdImage) {
            return null;
        }

        $width = imagesx($skin);
        $height = imagesy($skin);
        $scale = intdiv($width, 64);

        if ($scale < 1 || $width % 64 !== 0 || ($height !== $width && $height * 2 !== $width)) {
            return null;
        }

        $head = imagecreatetruecolor(8, 8);
        imagealphablending($head, false);
        imagesavealpha($head, true);
        imagefill($head, 0, 0, imagecolorallocatealpha($head, 0, 0, 0, 127));

        imagecopyresized($head, $skin, 0, 0, 8 * $scale, 8 * $scale, 8, 8, 8 * $scale, 8 * $scale);
        imagealphablending($head, true);
        imagecopyresized($head, $skin, 0, 0, 40 * $scale, 8 * $scale, 8, 8, 8 * $scale, 8 * $scale);

        ob_start();
        imagepng($head);

        return (string) ob_get_clean();
    }
}
