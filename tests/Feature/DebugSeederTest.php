<?php

namespace Tests\Feature;

use App\CommentStatus;
use App\Models\CoinTopUp;
use App\Models\NewsComment;
use App\Models\Order;
use App\Models\Player;
use App\Models\User;
use App\Models\WebBridgeSnapshot;
use App\OrderStatus;
use App\Services\ServerStatus;
use App\TopUpStatus;
use Database\Seeders\DebugSeeder;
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

    public function test_running_it_twice_does_not_duplicate_data(): void
    {
        $this->seed(DebugSeeder::class);
        $counts = [Player::query()->count(), Order::query()->count(), CoinTopUp::query()->count(), NewsComment::query()->count(), User::query()->count()];

        $this->seed(DebugSeeder::class);

        $this->assertSame($counts, [Player::query()->count(), Order::query()->count(), CoinTopUp::query()->count(), NewsComment::query()->count(), User::query()->count()]);
    }
}
