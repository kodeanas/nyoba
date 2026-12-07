<?php

namespace Database\Factories;

use App\Models\GalleryPost;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: sudah terbit (kemarin), komentar dibuka, tanpa media (tambahkan dengan ->has(GalleryMedia::factory())).
 *
 * @extends Factory<GalleryPost>
 */
class GalleryPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'gallery_album_id' => null,
            'caption' => fake()->sentence(12),
            'builder_name' => null,
            'is_pinned' => false,
            'comments_close_at' => null,
            'published_at' => now()->subDay(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['published_at' => null]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => ['published_at' => now()->addDay()]);
    }

    public function commentsClosed(): static
    {
        return $this->state(fn (): array => ['comments_close_at' => now()->subMinute()]);
    }
}
