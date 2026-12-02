<?php

namespace Tests\Feature;

use App\CommentStatus;
use App\Models\CoinTopUp;
use App\Models\NewsComment;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\Models\WebBridgeSnapshot;
use App\OrderStatus;
use App\Services\ServerStatus;
use App\TopUpStatus;
use Database\Seeders\DebugSeeder;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebugSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_every_area_with_consistent_data(): void
    {
        $this->seed(DebugSeeder::class);

        $this->assertDatabaseHas('users', ['email' => DebugSeeder::ADMIN_EMAIL]);
        $this->assertSame(8, Player::query()->count());

        foreach ([TopUpStatus::Paid, TopUpStatus::Pending, TopUpStatus::Expired, TopUpStatus::Failed] as $status) {
            $this->assertTrue(CoinTopUp::query()->where('status', $status)->exists(), "Tidak ada top up {$status->value}");
        }

        foreach ([OrderStatus::Completed, OrderStatus::Pending, OrderStatus::Rejected] as $status) {
            $this->assertTrue(Order::query()->where('status', $status)->exists(), "Tidak ada pesanan {$status->value}");
        }

        Player::query()->each(function (Player $player): void {
            $this->assertSame((int) $player->coinTransactions()->sum('amount'), $player->coin_balance, "Saldo {$player->name} tidak cocok dengan mutasi");
        });

        $this->assertTrue(NewsComment::query()->where('status', CommentStatus::Pending)->exists());
        $this->assertTrue(NewsComment::query()->whereNotNull('parent_id')->where('is_staff', true)->exists());
        $this->assertDatabaseHas('likes', ['likeable_type' => 'news_post']);
        $this->assertDatabaseCount('news_comment_reports', 2);
        $this->assertSame(2, WebBridgeSnapshot::query()->count());

        $status = app(ServerStatus::class);
        $this->assertTrue($status->isOnline());
        $this->assertSame(8, $status->onlineCount());

        $this->get(route('evertalemc.status'))->assertOk()->assertSee('NalaBlu');
    }

    public function test_catalog_is_completed_without_overwriting_admin_edits(): void
    {
        $this->seed(ServerSeeder::class);
        $server = Server::query()->where('slug', 'evertalemc')->firstOrFail();
        $rankCategory = ProductCategory::factory()->for($server)->create(['slug' => 'rank', 'name' => 'Rank Diedit Admin']);
        $rankCategory->products()->create(['name' => 'Noctis Diedit', 'slug' => 'noctis', 'price_coins' => 1]);

        $this->seed(DebugSeeder::class);

        $this->assertSame('Rank Diedit Admin', $rankCategory->refresh()->name);
        $this->assertSame(1, $rankCategory->products()->where('slug', 'noctis')->value('price_coins'));

        foreach (['balance', 'rank', 'tags', 'fishing-rod', 'efek-partikel'] as $slug) {
            $this->assertDatabaseHas('product_categories', ['server_id' => $server->id, 'slug' => $slug]);
        }

        foreach (['eclipsion', 'custom-rank', 'custom-tag', 'brankas', 'joran-badai', 'vip-30-hari', 'karung-promo', 'tag-nonaktif', 'jejak-api'] as $slug) {
            $this->assertDatabaseHas('products', ['slug' => $slug]);
        }

        $this->assertDatabaseHas('products', ['slug' => 'vip-30-hari', 'duration_days' => 30, 'discount_type' => 'fixed']);
        $this->assertDatabaseHas('products', ['slug' => 'tag-nonaktif', 'is_active' => false]);
    }

    public function test_running_it_twice_does_not_duplicate_data(): void
    {
        $this->seed(DebugSeeder::class);
        $counts = [Product::query()->count(), ProductCategory::query()->count(), Player::query()->count(), Order::query()->count(), CoinTopUp::query()->count(), NewsComment::query()->count(), User::query()->count()];

        $this->seed(DebugSeeder::class);

        $this->assertSame($counts, [Product::query()->count(), ProductCategory::query()->count(), Player::query()->count(), Order::query()->count(), CoinTopUp::query()->count(), NewsComment::query()->count(), User::query()->count()]);
    }
}
