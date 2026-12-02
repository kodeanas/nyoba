<?php

namespace Database\Factories;

use App\Models\Server;
use App\Models\VoteSite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoteSite>
 */
class VoteSiteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'name' => fake()->unique()->randomElement(['Minecraft-MP', 'MC Server List', 'TopG', 'Planet Minecraft', 'MinecraftServers.org']),
            'vote_url' => 'https://'.fake()->domainName().'/server/'.fake()->numberBetween(1000, 99999).'/vote',
            'description' => null,
            'logo_path' => null,
            'cooldown_hours' => 24,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
