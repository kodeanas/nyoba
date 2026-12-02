<?php

namespace Database\Seeders;

use App\Models\NewsPost;
use App\NewsTag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Berita awal (sama dengan contoh di desain beranda). Hanya diisi bila belum ada berita sama sekali.
 */
class NewsPostSeeder extends Seeder
{
    public function run(): void
    {
        if (NewsPost::query()->exists()) {
            return;
        }

        $posts = [
            [
                'title' => 'Season 3 Resmi Dimulai!',
                'tag' => NewsTag::Update,
                'author_name' => 'EverAdmin',
                'published_at' => now()->subDays(2),
                'body' => "Dunia Survival baru sudah dibuka! Ada **biome custom**, dungeon mingguan, dan sistem quest yang bikin petualangan makin seru.\n\n## Yang baru di Season 3\n\n- Biome custom di seluruh dunia Survival\n- Dungeon mingguan dengan hadiah berbeda tiap minggu\n- Sistem quest harian & mingguan\n\nSemua progres Season 2 dipindah ke *Hall of Fame*. Sampai jumpa di server!",
            ],
            [
                'title' => 'Event Build of the Month: Kastil Melayang',
                'tag' => NewsTag::Event,
                'author_name' => 'Kael',
                'published_at' => now()->subWeek(),
                'body' => "Bangun kastil melayang terbaikmu dan kirim screenshot ke channel **#showcase** di Discord.\n\n> Pemenang dapat rank **Lunaris** selama 30 hari plus tag eksklusif **[Architect]**.\n\nPenilaian berdasarkan kreativitas, detail, dan tema. Selamat membangun!",
            ],
        ];

        foreach ($posts as $post) {
            NewsPost::query()->create([
                ...$post,
                'slug' => Str::slug($post['title']),
                'excerpt' => NewsPost::excerptFrom($post['body']),
                'comments_enabled' => true,
            ]);
        }
    }
}
