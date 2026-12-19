<?php

use App\Models\Setting;
use App\Services\WebpImageStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Logo network & server diganti WebP seukuran tampilnya (±40 KB, sebelumnya ±400 KB PNG).
     * Logo bawaan "images/logo-*.png" diarahkan ke versi .webp-nya; logo hasil upload dikonversi lalu file lamanya dihapus.
     */
    public function up(): void
    {
        foreach (DB::table('servers')->get(['id', 'logo_path']) as $server) {
            $optimizedPath = $this->optimize($server->logo_path, WebpImageStore::LOGO_MAX_WIDTH, WebpImageStore::LOGO_MAX_HEIGHT);

            if ($optimizedPath !== $server->logo_path) {
                DB::table('servers')->where('id', $server->id)->update(['logo_path' => $optimizedPath]);
            }
        }

        $settings = [
            Setting::NETWORK_LOGO => [WebpImageStore::LOGO_MAX_WIDTH, WebpImageStore::LOGO_MAX_HEIGHT],
            Setting::NETWORK_ICON => [WebpImageStore::ICON_MAX_WIDTH, WebpImageStore::ICON_MAX_HEIGHT],
        ];

        foreach ($settings as $key => [$maxWidth, $maxHeight]) {
            $path = DB::table('settings')->where('key', $key)->value('value');
            $optimizedPath = $this->optimize($path, $maxWidth, $maxHeight);

            if ($optimizedPath !== $path) {
                DB::table('settings')->where('key', $key)->update(['value' => $optimizedPath]);
            }
        }
    }

    /**
     * Tidak dikembalikan: file upload lama sudah dihapus, dan versi WebP tetap bisa dipakai.
     */
    public function down(): void {}

    private function optimize(?string $path, int $maxWidth, int $maxHeight): ?string
    {
        if (blank($path) || str_ends_with($path, '.webp')) {
            return $path;
        }

        if (str_starts_with($path, 'images/')) {
            $bundledWebp = preg_replace('/\.\w+$/', '.webp', $path);

            return is_file(public_path($bundledWebp)) ? $bundledWebp : $path;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            return $path;
        }

        $webp = app(WebpImageStore::class)->fittedWebpFromBinary((string) $disk->get($path), $maxWidth, $maxHeight);

        if ($webp === null) {
            return $path;
        }

        $optimizedPath = dirname($path).'/'.Str::uuid()->toString().'.webp';
        $disk->put($optimizedPath, $webp);
        $disk->delete($path);

        return $optimizedPath;
    }
};
