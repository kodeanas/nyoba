<?php

namespace Database\Factories;

use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Server>
 */
class ServerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::studly(fake()->unique()->word()).'MC';

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'logo_path' => null,
            'accent_color' => fake()->randomElement(['gold', 'jackal', 'amethyst', 'frost']),
            'address' => 'play.'.Str::lower($name).'.net',
            'modes' => 'Survival · Skyblock',
            'is_coming_soon' => false,
            'sort_order' => 0,
        ];
    }

    public function comingSoon(): static
    {
        return $this->state(fn (): array => ['is_coming_soon' => true]);
    }
}
