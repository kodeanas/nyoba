<?php

namespace Database\Factories;

use App\FulfillmentMode;
use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\OrderStatus;
use App\PaymentGateway;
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
            'price' => 50_000,
            'fulfillment_mode' => FulfillmentMode::Manual,
            'custom_inputs' => [['label' => 'Teks tag', 'type' => 'text', 'value' => '[Sultan]']],
            'status' => OrderStatus::Pending,
            'gateway' => PaymentGateway::Midtrans,
            'gateway_mode' => 'sandbox',
            'expires_at' => now()->addMinutes(Order::PAYMENT_WINDOW_MINUTES),
            'paid_at' => now(),
        ];
    }

    /**
     * Belum dibayar, QR Midtrans Snap (Sandbox) masih berlaku.
     */
    public function awaitingPayment(): static
    {
        return $this->state(fn (): array => [
            'status' => OrderStatus::AwaitingPayment,
            'paid_at' => null,
            'snap_token' => fake()->uuid(),
            'snap_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/'.fake()->uuid(),
        ]);
    }

    /**
     * Belum dibayar lewat Tripay (QR tampil di halaman), mode Sandbox.
     */
    public function tripay(): static
    {
        return $this->awaitingPayment()->state(fn (): array => [
            'gateway' => PaymentGateway::Tripay,
            'gateway_status' => 'unpaid',
            'gateway_transaction_id' => 'DEV-T'.fake()->unique()->numerify('########'),
            'snap_token' => null,
            'snap_redirect_url' => null,
            'checkout_url' => 'https://tripay.co.id/checkout/'.fake()->uuid(),
            'qr_url' => 'https://tripay.co.id/qr/'.fake()->uuid(),
            'qr_string' => '00020101021226'.fake()->numerify('##########'),
        ]);
    }

    /**
     * Belum dibayar dan batas waktunya sudah lewat.
     */
    public function overdue(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinutes(10)]);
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
