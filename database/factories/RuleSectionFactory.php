<?php

namespace Database\Factories;

use App\Models\RuleSection;
use App\Models\Server;
use App\RuleSectionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RuleSection>
 */
class RuleSectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'title' => fake()->unique()->randomElement(['Umum', 'Chat', 'Gameplay & PvP', 'Bangunan & Claim', 'Cheat & Mod', 'Trading & Store']),
            'type' => RuleSectionType::Rules,
            'rules' => [
                ['text' => fake()->sentence(), 'punishment' => 'Mute 30 menit'],
                ['text' => fake()->sentence(), 'punishment' => null],
            ],
            'body' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function text(string $body = 'Teks **bebas**.'): static
    {
        return $this->state(fn (): array => ['type' => RuleSectionType::Text, 'rules' => null, 'body' => $body]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
