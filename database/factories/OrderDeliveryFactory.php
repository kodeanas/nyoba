<?php

namespace Database\Factories;

use App\DeliveryStatus;
use App\Models\Order;
use App\Models\OrderDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OrderDelivery>
 */
class OrderDeliveryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_id' => 'dlv_'.Str::lower((string) Str::ulid()),
            'order_id' => Order::factory(),
            'player_uuid' => (string) Str::uuid(),
            'player_name' => fake()->regexify('[A-Za-z][A-Za-z0-9_]{5,12}'),
            'is_bedrock' => false,
            'commands' => ['lp user Steve parent set lunaris'],
            'requires_online' => false,
            'status' => DeliveryStatus::Waiting,
        ];
    }

    public function sent(int $secondsAgo = 10): static
    {
        return $this->state(fn (): array => ['status' => DeliveryStatus::Sent, 'attempts' => 1, 'last_sent_at' => now()->subSeconds($secondsAgo)]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => DeliveryStatus::Failed, 'attempts' => 1, 'output' => 'Unknown command']);
    }
}
