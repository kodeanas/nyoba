<?php

namespace Database\Factories;

use App\Models\CoinPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoinPackage>
 */
class CoinPackageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $coins = fake()->randomElement([100, 250, 500, 1000]);

        return [
            'name' => "{$coins} Coin",
            'coin_amount' => $coins,
            'price' => $coins * 100,
            'badge' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
