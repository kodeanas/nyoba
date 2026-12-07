<?php

namespace Database\Factories;

use App\CommentStatus;
use App\Models\GalleryComment;
use App\Models\GalleryPost;
use App\Models\NewsComment;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GalleryComment>
 */
class GalleryCommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gallery_post_id' => GalleryPost::factory(),
            'parent_id' => null,
            'player_id' => Player::factory(),
            'author_name' => fn (array $attributes): string => Player::query()->find($attributes['player_id'])?->name ?? 'Steve',
            'is_staff' => false,
            'body' => fake()->sentence(),
            'status' => CommentStatus::Visible,
            'held_reason' => null,
            'ip_hash' => NewsComment::hashIp(fake()->ipv4()),
        ];
    }

    public function pending(string $reason = 'Berisi link'): static
    {
        return $this->state(fn (): array => ['status' => CommentStatus::Pending, 'held_reason' => $reason]);
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['status' => CommentStatus::Hidden]);
    }
}
