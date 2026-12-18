<?php

namespace Database\Seeders;

use App\BannerTone;
use App\Models\Server;
use Illuminate\Database\Seeder;

/**
 * Banner promo awal beranda EvertaleMC (sama dengan desain awal).
 * Hanya diisi bila server belum punya banner sama sekali, jadi banner dari panel admin tidak tertimpa.
 */
class PromoBannerSeeder extends Seeder
{
    public function run(): void
    {
        $server = Server::query()->where('slug', 'evertalemc')->firstOrFail();

        if ($server->promoBanners()->exists()) {
            return;
        }

        $banners = [
            [
                'badge_text' => 'Promo terbatas · s/d 7 Des', 'badge_icon' => 'zap', 'badge_tone' => BannerTone::Red,
                'title' => 'Season 3 Sale', 'highlight' => 'Diskon 25% Semua Rank',
                'description' => 'Rayakan dibukanya Season 3 — semua rank dan crate key lagi diskon. Jangan sampai kelewatan!',
                'cta_label' => 'Belanja sekarang', 'cta_url' => '#rank',
                'tone' => BannerTone::Gold, 'image_path' => 'images/banner-evertalemc.png',
            ],
            [
                'badge_text' => 'Rank tertinggi', 'badge_icon' => 'crown', 'badge_tone' => BannerTone::Amethyst,
                'title' => 'Jadi legenda dengan', 'highlight' => 'Rank Eclipsion',
                'description' => 'Prefix eksklusif, kit mingguan, /fly di lobby, dan akses semua perks rank di bawahnya.',
                'cta_label' => 'Lihat detail', 'cta_url' => '#rank',
                'tone' => BannerTone::Amethyst, 'image_path' => null,
            ],
            [
                'badge_text' => 'Langsung masuk', 'badge_icon' => 'zap', 'badge_tone' => BannerTone::Emerald,
                'title' => 'Top up Balance,', 'highlight' => 'mulai Rp10.000',
                'description' => 'Isi saldo in-game buat belanja di shop, ikut lelang, atau jual-beli dengan pemain lain.',
                'cta_label' => 'Lihat paket Balance', 'cta_url' => '#promo',
                'tone' => BannerTone::Emerald, 'image_path' => null,
            ],
        ];

        foreach ($banners as $index => $banner) {
            $server->promoBanners()->create([...$banner, 'sort_order' => $index + 1, 'is_active' => true]);
        }
    }
}
