<?php

namespace Database\Factories;

use App\FulfillmentMode;
use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\OrderStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'EVT-'.fake()->unique()->regexify('[2-9A-HJKMNP-Z]{6}'),
            'server_id' => Server::factory(),
            'player_id' => Player::factory(),
            'product_id' => null,
            'product_name' => 'Custom Tag',
            'category_name' => 'Tags',
            'price_coins' => 50,
            'fulfillment_mode' => FulfillmentMode::Manual,
            'custom_inputs' => [['label' => 'Teks tag', 'type' => 'text', 'value' => '[Sultan]']],
            'status' => OrderStatus::Pending,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => OrderStatus::Completed, 'processed_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['status' => OrderStatus::Rejected, 'admin_note' => 'Nama mengandung kata kasar.', 'processed_at' => now()]);
    }
}
