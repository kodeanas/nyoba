<?php

namespace Database\Factories;

use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->regexify('[A-Za-z][A-Za-z0-9_]{5,12}'),
            'edition' => 'java',
            'coin_balance' => 120,
        ];
    }

    public function withCoins(int $coins): static
    {
        return $this->state(fn (): array => ['coin_balance' => $coins]);
    }
}
