<?php

namespace Database\Factories;

use App\DiscountType;
use App\FulfillmentMode;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word());

        return [
            'product_category_id' => ProductCategory::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'price' => fake()->numberBetween(5, 300) * 1_000,
            'discount_type' => null,
            'discount_value' => null,
            'badge' => null,
            'duration_days' => null,
            'short_description' => fake()->sentence(),
            'benefits' => [],
            'delivery_commands' => ['give {player} diamond 1'],
            'type_attributes' => [],
            'sort_order' => 0,
            'is_active' => true,
            'is_featured' => false,
        ];
    }

    /**
     * Produk custom (diproses admin) dengan isian form.
     *
     * @param  list<array{key: string, label: string, type: string, required: bool, placeholder?: string|null}>|null  $fields
     */
    /**
     * Harga per durasi, mis. ['30' => 60_000, 'permanen' => 200_000]. Command otomatis memakai durasinya.
     *
     * @param  array<string, int>  $pricesByDuration
     */
    public function withDurationPrices(array $pricesByDuration): static
    {
        return $this->state(fn (): array => [
            'duration_prices' => collect($pricesByDuration)->mapWithKeys(fn (int $price, string|int $key): array => [(string) $key => [
                'price' => $price,
                'discount_type' => null,
                'discount_value' => null,
                'delivery_commands' => [$key === 'permanen' ? 'lp user {player} parent set vip' : "lp user {player} parent addtemp vip {$key}d accumulate"],
            ]])->all(),
        ]);
    }

    public function custom(?array $fields = null): static
    {
        return $this->state(fn (): array => [
            'fulfillment_mode' => FulfillmentMode::Manual,
            'delivery_commands' => [],
            'custom_fields' => $fields ?? [
                ['key' => 'teks-tag', 'label' => 'Teks tag', 'type' => 'text', 'required' => true, 'placeholder' => '[Sultan]'],
                ['key' => 'warna', 'label' => 'Warna', 'type' => 'color', 'required' => true, 'placeholder' => null],
                ['key' => 'catatan', 'label' => 'Catatan', 'type' => 'textarea', 'required' => false, 'placeholder' => null],
            ],
        ]);
    }

    public function discounted(DiscountType $type, int $value): static
    {
        return $this->state(fn (): array => ['discount_type' => $type, 'discount_value' => $value]);
    }
}
