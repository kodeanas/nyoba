<?php

namespace Database\Factories;

use App\GalleryMediaType;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: foto (path palsu, tanpa file). Pakai ->youtube() untuk video.
 *
 * @extends Factory<GalleryMedia>
 */
class GalleryMediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->uuid();

        return [
            'gallery_post_id' => GalleryPost::factory(),
            'type' => GalleryMediaType::Image,
            'path' => GalleryPost::IMAGE_DIRECTORY."/{$name}.webp",
            'thumbnail_path' => GalleryPost::IMAGE_DIRECTORY."/thumbs/{$name}.webp",
            'youtube_id' => null,
            'sort_order' => 0,
        ];
    }

    public function youtube(string $videoId = 'MmB9b5njVbA'): static
    {
        return $this->state(fn (): array => [
            'type' => GalleryMediaType::Youtube,
            'path' => null,
            'thumbnail_path' => null,
            'youtube_id' => $videoId,
        ]);
    }
}
