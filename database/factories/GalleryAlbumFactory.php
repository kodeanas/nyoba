<?php

namespace Database\Factories;

use App\Models\GalleryAlbum;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<GalleryAlbum>
 */
class GalleryAlbumFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->randomElement(['Spawn', 'Event', 'Build Pemain', 'Video', 'Season', 'Komunitas']).' '.fake()->unique()->numberBetween(1, 9999);

        return [
            'server_id' => Server::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'sort_order' => 0,
        ];
    }
}
