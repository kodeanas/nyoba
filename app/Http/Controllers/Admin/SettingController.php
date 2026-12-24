<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServerProfileRequest;
use App\Http\Requests\Admin\SettingRequest;
use App\LegalPage;
use App\Models\Product;
use App\Models\Server;
use App\Models\Setting;
use App\PaymentGateway;
use App\Services\WebpImageStore;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Global Setting — berlaku untuk semua server. Dibagi per tab: Tampilan, Server, Sosial media, Pembayaran, Maintenance, Lainnya.
 */
class SettingController extends Controller
{
    public const TABS = [
        'tampilan' => 'Logo & teks',
        'server' => 'Server',
        'sosial' => 'Sosial media',
        'pembayaran' => 'Pembayaran',
        'maintenance' => 'Maintenance',
        'legal' => 'Halaman legal',
        'lainnya' => 'WhatsApp & komentar',
    ];

    /** Kolom setting teks biasa yang disimpan apa adanya bila dikirim. */
    private const PLAIN_FIELDS = [
        'whatsapp_admin_number' => Setting::WHATSAPP_ADMIN_NUMBER,
        'landing_title' => Setting::LANDING_TITLE,
        'landing_subtitle' => Setting::LANDING_SUBTITLE,
        'social_discord_url' => Setting::SOCIAL_DISCORD_URL,
        'social_discord_label' => Setting::SOCIAL_DISCORD_LABEL,
        'social_tiktok_url' => Setting::SOCIAL_TIKTOK_URL,
        'social_youtube_url' => Setting::SOCIAL_YOUTUBE_URL,
        'social_instagram_url' => Setting::SOCIAL_INSTAGRAM_URL,
        'payment_gateway' => Setting::PAYMENT_GATEWAY,
        'payment_fee_flat' => Setting::PAYMENT_FEE_FLAT,
        'payment_fee_percent' => Setting::PAYMENT_FEE_PERCENT,
        'maintenance_enabled' => Setting::MAINTENANCE_ENABLED,
        'maintenance_message' => Setting::MAINTENANCE_MESSAGE,
        'maintenance_until' => Setting::MAINTENANCE_UNTIL,
    ];

    /** Kolom daftar (satu item per baris). */
    private const LIST_FIELDS = [
        'staff_nicknames' => Setting::STAFF_NICKNAMES,
        'banned_words' => Setting::BANNED_WORDS,
    ];

    /** Upload logo network: input => [key setting, lebar maks, tinggi maks]. Disimpan sebagai WebP seukuran tampilnya. */
    private const IMAGE_FIELDS = [
        'network_logo' => [Setting::NETWORK_LOGO, WebpImageStore::LOGO_MAX_WIDTH, WebpImageStore::LOGO_MAX_HEIGHT],
        'network_icon' => [Setting::NETWORK_ICON, WebpImageStore::ICON_MAX_WIDTH, WebpImageStore::ICON_MAX_HEIGHT],
    ];

    public function edit(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'tampilan';

        return view('admin.settings.edit', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'servers' => Server::query()->ordered()->get(),
            'whatsappAdminNumber' => Setting::get(Setting::WHATSAPP_ADMIN_NUMBER),
            'staffNicknames' => Setting::list(Setting::STAFF_NICKNAMES),
            'bannedWords' => Setting::list(Setting::BANNED_WORDS),
            'gateways' => PaymentGateway::cases(),
            'activeGateway' => PaymentGateway::active(),
        ]);
    }

    /**
     * Simpan isian yang dikirim tab yang sedang dibuka saja.
     */
    public function update(SettingRequest $request, WebpImageStore $images): RedirectResponse
    {
        foreach (self::PLAIN_FIELDS as $field => $key) {
            if ($request->has($field)) {
                Setting::put($key, $request->validated($field) ?? '');
            }
        }

        foreach (self::LIST_FIELDS as $field => $key) {
            if ($request->has($field)) {
                Setting::put($key, $request->listValue($field));
            }
        }

        foreach (LegalPage::cases() as $legalPage) {
            if ($request->has($legalPage->inputName())) {
                $legalPage->saveBody($request->input($legalPage->inputName()));
            }
        }

        foreach (self::IMAGE_FIELDS as $field => [$key, $maxWidth, $maxHeight]) {
            $uploadedImage = $request->file($field);

            if ($uploadedImage !== null) {
                $this->deleteUploadedImage(Setting::get($key));
                Setting::put($key, $images->storeFitted($uploadedImage, Setting::IMAGE_DIRECTORY, $maxWidth, $maxHeight));
            } elseif ($request->boolean("reset_{$field}")) {
                $this->deleteUploadedImage(Setting::get($key));
                Setting::put($key, null);
            }
        }

        return redirect()->route('admin.settings', ['tab' => $this->returnTab($request)])
            ->with('status', 'Pengaturan berhasil disimpan.');
    }

    public function updateServer(ServerProfileRequest $request, Server $server, WebpImageStore $images): RedirectResponse
    {
        $attributes = $request->safe()->except([
            'logo', 'icon', 'hero_image', 'hero_video', 'theme_color_reset', 'icon_reset', 'hero_image_reset', 'hero_video_reset',
        ]);
        $uploadedLogo = $request->file('logo');

        if ($uploadedLogo !== null) {
            $this->deleteUploadedImage($server->logo_path);
            $attributes['logo_path'] = $images->storeFitted($uploadedLogo, Server::IMAGE_DIRECTORY, WebpImageStore::LOGO_MAX_WIDTH, WebpImageStore::LOGO_MAX_HEIGHT);
        }

        if ($request->validated('theme_color_reset')) {
            $attributes['theme_color'] = null;
        } elseif (filled($attributes['theme_color'] ?? null)) {
            $attributes['theme_color'] = strtolower($attributes['theme_color']);
        }

        $attributes['icon_path'] = $this->replaceUpload($request, 'icon', $server->icon_path,
            fn (UploadedFile $file): string => $images->storeFitted($file, Server::IMAGE_DIRECTORY, WebpImageStore::ICON_MAX_WIDTH, WebpImageStore::ICON_MAX_HEIGHT));
        $attributes['hero_image_path'] = $this->replaceUpload($request, 'hero_image', $server->hero_image_path,
            fn (UploadedFile $file): string => $images->storeFitted($file, Server::IMAGE_DIRECTORY.'/hero', WebpImageStore::HERO_MAX_WIDTH, WebpImageStore::HERO_MAX_HEIGHT));
        $attributes['hero_video_path'] = $this->replaceUpload($request, 'hero_video', $server->hero_video_path,
            fn (UploadedFile $file): string => $file->store(Server::IMAGE_DIRECTORY.'/hero', 'public'));

        $server->update($attributes);

        return redirect()->to(route('admin.settings', ['tab' => 'server']).'#server-'.$server->slug)
            ->with('status', "Profil {$server->name} berhasil disimpan.");
    }

    /**
     * File upload tampilan server: file baru menggantikan yang lama, centang "hapus" mengosongkan.
     *
     * @param  Closure(UploadedFile): string  $store
     */
    private function replaceUpload(ServerProfileRequest $request, string $field, ?string $currentPath, Closure $store): ?string
    {
        $uploadedFile = $request->file($field);

        if ($uploadedFile === null && ! $request->validated($field.'_reset')) {
            return $currentPath;
        }

        $this->deleteUploadedImage($currentPath);

        return $uploadedFile === null ? null : $store($uploadedFile);
    }

    private function returnTab(Request $request): string
    {
        $tab = (string) $request->input('tab');

        return array_key_exists($tab, self::TABS) ? $tab : 'tampilan';
    }

    /**
     * Hapus file hasil upload. Aset bawaan (images/...) diabaikan.
     */
    private function deleteUploadedImage(?string $path): void
    {
        if (is_string($path) && $path !== '' && ! Product::isBundledImage($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
