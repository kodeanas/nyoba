<?php

namespace Database\Factories;

use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductCategory>
 */
class ProductCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'server_id' => Server::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'icon' => fake()->randomElement(array_keys(ProductCategory::ICONS)),
            'display_type' => ProductDisplayType::Item,
            'description' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function ofType(ProductDisplayType $displayType): static
    {
        return $this->state(fn (): array => ['display_type' => $displayType]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
