<?php

namespace Database\Factories;

use App\Models\CoinTopUp;
use App\Models\Player;
use App\PaymentGateway;
use App\TopUpStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoinTopUp>
 */
class CoinTopUpFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'TOPUP-'.strtoupper(fake()->unique()->bothify('??##??##??')),
            'player_id' => Player::factory()->withCoins(0),
            'coin_package_id' => null,
            'package_name' => '250 Coin',
            'coin_amount' => 250,
            'price' => 25_000,
            'status' => TopUpStatus::Pending,
            'gateway' => PaymentGateway::Midtrans,
            'gateway_mode' => 'sandbox',
            'snap_token' => fake()->uuid(),
            'snap_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/'.fake()->uuid(),
            'expires_at' => now()->addMinutes(CoinTopUp::PAYMENT_WINDOW_MINUTES),
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => TopUpStatus::Paid,
            'gateway_status' => 'settlement',
            'payment_type' => 'qris',
            'paid_at' => now(),
        ]);
    }

    /**
     * Dibuat lewat Tripay (QR tampil di halaman), mode Sandbox.
     */
    public function tripay(): static
    {
        return $this->state(fn (): array => [
            'gateway' => PaymentGateway::Tripay,
            'gateway_mode' => 'sandbox',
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
     * Masih menunggu tetapi batas waktu bayarnya sudah lewat.
     */
    public function overdue(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinutes(10)]);
    }
}
