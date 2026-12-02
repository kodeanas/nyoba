<?php

namespace Database\Seeders;

use App\Models\CoinPackage;
use Illuminate\Database\Seeder;

/**
 * Paket top up Coin awal (kurs contoh Rp100/Coin, tanpa bonus). Hanya diisi bila belum ada paket sama sekali,
 * jadi aman dijalankan ulang tanpa menimpa harga yang sudah diatur admin.
 */
class CoinPackageSeeder extends Seeder
{
    public function run(): void
    {
        if (CoinPackage::query()->exists()) {
            return;
        }

        $packages = [
            ['name' => 'Kantong Kecil', 'coin_amount' => 100, 'price' => 10_000, 'badge' => null],
            ['name' => 'Kantong Sedang', 'coin_amount' => 250, 'price' => 25_000, 'badge' => null],
            ['name' => 'Peti Coin', 'coin_amount' => 500, 'price' => 50_000, 'badge' => 'Terlaris'],
            ['name' => 'Brankas Coin', 'coin_amount' => 1000, 'price' => 100_000, 'badge' => null],
        ];

        foreach ($packages as $index => $package) {
            CoinPackage::query()->create([...$package, 'sort_order' => $index + 1, 'is_active' => true]);
        }
    }
}
