<?php

namespace Database\Seeders;

use App\Models\Server;
use Illuminate\Database\Seeder;

class ServerSeeder extends Seeder
{
    /**
     * Empat server Evertale Network (urutan = posisi di halaman root).
     * Server yang sudah ada tidak ditimpa: hanya kolom profil yang masih kosong yang diisi nilai awal,
     * supaya perubahan dari Global Setting tetap aman.
     */
    public function run(): void
    {
        $servers = [
            [
                'slug' => 'evertalemc', 'name' => 'EvertaleMC', 'logo_path' => 'images/logo-evertalemc.webp', 'accent_color' => 'gold',
                'address' => 'play.evertalemc.net', 'bedrock_port' => 19132, 'versions' => '1.20 – 1.21.x', 'modes' => 'Survival · Skyblock', 'is_coming_soon' => false,
                'tagline' => 'Main bareng dari HP, PC, atau konsol.',
                'subtitle' => 'Server Minecraft Java & Bedrock Indonesia. Salin alamatnya, buka Minecraft, langsung masuk.',
                'description' => 'EvertaleMC adalah server Minecraft Java & Bedrock Indonesia dengan mode Survival dan Skyblock. Main dari HP, PC, atau konsol — semua bisa gabung di dunia yang sama.',
            ],
            [
                'slug' => 'jackalsid', 'name' => 'JackalsID', 'logo_path' => 'images/logo-jackalsid.webp', 'accent_color' => 'jackal',
                'address' => 'play.jackals.id', 'bedrock_port' => 19132, 'versions' => null, 'modes' => 'Factions · PvP', 'is_coming_soon' => true,
                'tagline' => 'Bangun faksimu, kuasai dunia.',
                'subtitle' => 'Server Factions & PvP Indonesia. Segera hadir!',
                'description' => 'JackalsID adalah server Minecraft Factions & PvP Indonesia — bentuk tim, bangun markas, dan rebut wilayah lawan.',
            ],
            [
                'slug' => 'mythravenmc', 'name' => 'MythRavenMC', 'logo_path' => 'images/logo-mythraven.webp', 'accent_color' => 'amethyst',
                'address' => 'play.mythraven.net', 'bedrock_port' => 19132, 'versions' => null, 'modes' => 'RPG · Dungeon', 'is_coming_soon' => true,
                'tagline' => 'Petualangan RPG penuh misteri.',
                'subtitle' => 'Server RPG & Dungeon Indonesia. Segera hadir!',
                'description' => 'MythRavenMC adalah server Minecraft RPG Indonesia dengan class, quest, dan dungeon penuh bos.',
            ],
            [
                'slug' => 'clutchpvp', 'name' => 'ClutchPvP', 'logo_path' => 'images/logo-clutchpvp.webp', 'accent_color' => 'frost',
                'address' => 'play.clutchpvp.net', 'bedrock_port' => 19132, 'versions' => null, 'modes' => 'Practice · Duels', 'is_coming_soon' => true,
                'tagline' => 'Asah skill PvP-mu.',
                'subtitle' => 'Server Practice & Duels Indonesia. Segera hadir!',
                'description' => 'ClutchPvP adalah server Minecraft Practice & Duels Indonesia untuk kamu yang ingin jadi jago PvP.',
            ],
        ];

        foreach ($servers as $sortOrder => $attributes) {
            $server = Server::query()->firstOrCreate(
                ['slug' => $attributes['slug']],
                [...$attributes, 'sort_order' => $sortOrder + 1],
            );

            foreach (['tagline', 'subtitle', 'description', 'bedrock_port', 'versions'] as $profileField) {
                if (blank($server->{$profileField}) && filled($attributes[$profileField])) {
                    $server->{$profileField} = $attributes[$profileField];
                }
            }

            $server->save();
        }
    }
}
