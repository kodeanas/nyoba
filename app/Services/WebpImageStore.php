<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Simpan foto upload sebagai WebP terkompresi (pakai GD bawaan PHP, tanpa paket tambahan):
 * versi penuh (sisi terpanjang maks FULL_MAX_EDGE px) dan thumbnail persegi untuk grid.
 */
class WebpImageStore
{
    public const FULL_MAX_EDGE = 1920;

    public const THUMBNAIL_SIZE = 600;

    public const FULL_QUALITY = 82;

    public const THUMBNAIL_QUALITY = 75;

    /** Logo besar (network & server): tampil paling tinggi ±160 px, disimpan 2× supaya tetap tajam di layar HP. */
    public const LOGO_MAX_WIDTH = 1000;

    public const LOGO_MAX_HEIGHT = 360;

    /** Logo kecil di navbar & ikon tab browser. */
    public const ICON_MAX_WIDTH = 256;

    public const ICON_MAX_HEIGHT = 128;

    public const LOGO_QUALITY = 88;

    /** Background hero server (layar penuh). */
    public const HERO_MAX_WIDTH = 1920;

    public const HERO_MAX_HEIGHT = 1200;

    /**
     * @return array{path: string, thumbnail_path: string}
     */
    public function store(UploadedFile $file, string $directory): array
    {
        $source = $this->load($file);
        $name = Str::uuid()->toString();

        $paths = [
            'path' => "{$directory}/{$name}.webp",
            'thumbnail_path' => "{$directory}/thumbs/{$name}.webp",
        ];

        Storage::disk('public')->put($paths['path'], $this->encode($this->resizeWithin($source, self::FULL_MAX_EDGE), self::FULL_QUALITY));
        Storage::disk('public')->put($paths['thumbnail_path'], $this->encode($this->squareThumbnail($source, self::THUMBNAIL_SIZE), self::THUMBNAIL_QUALITY));

        return $paths;
    }

    /**
     * Logo/ikon: dikecilkan sampai muat di batas ukuran lalu disimpan sebagai WebP (latar transparan tetap).
     *
     * @return string path di disk public
     */
    public function storeFitted(UploadedFile $file, string $directory, int $maxWidth, int $maxHeight): string
    {
        $path = $directory.'/'.Str::uuid()->toString().'.webp';
        Storage::disk('public')->put($path, $this->fittedWebp($this->load($file), $maxWidth, $maxHeight));

        return $path;
    }

    /**
     * Sama seperti storeFitted(), untuk isi file yang sudah ada. Null bila bukan gambar.
     */
    public function fittedWebpFromBinary(string $binary, int $maxWidth, int $maxHeight): ?string
    {
        $image = @imagecreatefromstring($binary);

        if (! $image instanceof GdImage) {
            return null;
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $this->fittedWebp($image, $maxWidth, $maxHeight);
    }

    private function fittedWebp(GdImage $source, int $maxWidth, int $maxHeight): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxWidth / $width, $maxHeight / $height);

        return $this->encode(
            $this->copyResized($source, 0, 0, $width, $height, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))),
            self::LOGO_QUALITY,
        );
    }

    private function load(UploadedFile $file): GdImage
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $image instanceof GdImage) {
            throw new RuntimeException('Gambar tidak bisa dibaca.');
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $this->applyExifOrientation($image, $file);
    }

    /**
     * Foto dari HP sering tersimpan miring dengan penanda orientasi EXIF. Putar sesuai penanda itu.
     */
    private function applyExifOrientation(GdImage $image, UploadedFile $file): GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        return imagerotate($image, $angle, 0);
    }

    private function resizeWithin(GdImage $source, int $maxEdge): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxEdge / max($width, $height));

        return $this->copyResized($source, 0, 0, $width, $height, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
    }

    private function squareThumbnail(GdImage $source, int $size): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $target = min($size, $side);

        return $this->copyResized($source, intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side, $target, $target);
    }

    private function copyResized(GdImage $source, int $sourceX, int $sourceY, int $sourceWidth, int $sourceHeight, int $width, int $height): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, $sourceX, $sourceY, $width, $height, $sourceWidth, $sourceHeight);

        return $canvas;
    }

    private function encode(GdImage $image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, $quality);

        return (string) ob_get_clean();
    }
}
