<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        /** Admin contoh hanya untuk lokal. Di production buat admin lewat `php artisan admin:buat`. */
        if (app()->isLocal()) {
            User::query()->firstOrCreate(
                ['email' => 'test@example.com'],
                ['name' => 'Test User', 'password' => 'password'],
            );
        }

        $this->call([
            ServerSeeder::class,
            StoreCatalogSeeder::class,
            PromoBannerSeeder::class,
            NewsPostSeeder::class,
            CoinPackageSeeder::class,
            RuleSectionSeeder::class,
        ]);
    }
}
