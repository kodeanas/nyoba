<?php

namespace Database\Factories;

use App\BannerTone;
use App\Models\PromoBanner;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromoBanner>
 */
class PromoBannerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'badge_text' => 'Promo terbatas',
            'badge_icon' => 'zap',
            'badge_tone' => BannerTone::Red,
            'title' => fake()->unique()->words(3, true),
            'highlight' => 'Diskon '.fake()->numberBetween(10, 50).'%',
            'description' => fake()->sentence(),
            'cta_label' => 'Belanja sekarang',
            'cta_url' => '/evertalemc/store',
            'tone' => BannerTone::Gold,
            'image_path' => null,
            'starts_at' => null,
            'ends_at' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => ['starts_at' => now()->addDay()]);
    }

    public function ended(): static
    {
        return $this->state(fn (): array => ['ends_at' => now()->subDay()]);
    }
}
