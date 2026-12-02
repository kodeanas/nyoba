<?php

namespace Database\Factories;

use App\Models\NewsPost;
use App\NewsTag;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NewsPost>
 */
class NewsPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->unique()->words(4, true));
        $body = fake()->paragraphs(2, true);

        return [
            'title' => $title,
            'slug' => Str::slug($title),
            'tag' => NewsTag::Update,
            'cover_path' => null,
            'excerpt' => NewsPost::excerptFrom($body),
            'body' => $body,
            'author_name' => 'EverAdmin',
            'is_pinned' => false,
            'comments_enabled' => true,
            'views_count' => 0,
            'published_at' => now()->subHour(),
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

    public function pinned(): static
    {
        return $this->state(fn (): array => ['is_pinned' => true]);
    }

    public function commentsDisabled(): static
    {
        return $this->state(fn (): array => ['comments_enabled' => false]);
    }
}
