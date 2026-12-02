<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use Database\Seeders\ServerSeeder;
use Database\Seeders\StoreCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_every_evertale_category_with_products(): void
    {
        $this->seed([ServerSeeder::class, StoreCatalogSeeder::class]);

        $evertale = Server::query()->where('slug', 'evertalemc')->firstOrFail();

        $productCountsByCategory = ProductCategory::query()
            ->whereBelongsTo($evertale)
            ->withCount('products')
            ->ordered()
            ->pluck('products_count', 'slug')
            ->all();

        $this->assertSame(['balance' => 4, 'rank' => 7, 'tags' => 9, 'fishing-rod' => 4], $productCountsByCategory);
        $this->assertSame(0, Product::query()->whereNull('short_description')->count());
        $this->assertSame(0, Product::query()->whereNull('benefits')->count());
        $this->assertFalse(Product::query()->where('slug', 'everie')->exists(), 'Everie gratis, tidak boleh dijual.');
    }

    public function test_running_it_twice_does_not_duplicate_data(): void
    {
        $this->seed([ServerSeeder::class, StoreCatalogSeeder::class, StoreCatalogSeeder::class]);

        $this->assertDatabaseCount('product_categories', 4);
        $this->assertDatabaseCount('products', 24);
    }
}
