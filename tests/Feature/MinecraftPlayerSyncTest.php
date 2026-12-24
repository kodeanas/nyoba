<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\MinecraftPlayer;
use App\Models\Order;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Services\MinecraftPlayerDirectory;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SendsWebBridgeRequests;
use Tests\TestCase;

class MinecraftPlayerSyncTest extends TestCase
{
    use RefreshDatabase;
    use SendsWebBridgeRequests;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureWebBridgeSecret();
        $this->seed(ServerSeeder::class);
    }

    public function test_full_sync_is_stored_in_batches_and_completes_on_the_last_batch(): void
    {
        $this->sendToWebBridge('players', $this->playersPayload(1, 2, [
            ['uuid' => 'AAAA-1', 'name' => 'NalaBlu', 'bedrock' => false, 'firstJoin' => 1730000000, 'lastSeen' => 1764590000],
        ]))->assertOk()->assertJson(['received' => 1, 'syncComplete' => false]);

        $this->assertFalse(app(MinecraftPlayerDirectory::class)->isEnforcing(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole()));

        $this->sendToWebBridge('players', $this->playersPayload(2, 2, [
            ['uuid' => 'bbbb-2', 'name' => '.chesiremate', 'bedrock' => true, 'firstJoin' => null, 'lastSeen' => null],
            ['uuid' => '', 'name' => 'TanpaUuid'],
        ]))->assertOk()->assertJson(['received' => 1, 'syncComplete' => true]);

        $this->assertTrue(app(MinecraftPlayerDirectory::class)->isEnforcing(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole()));
        $this->assertSame(2, MinecraftPlayer::query()->count());
        $this->assertDatabaseHas('minecraft_players', ['uuid' => 'aaaa-1', 'name_lower' => 'nalablu', 'is_bedrock' => false]);
        $this->assertDatabaseHas('minecraft_players', ['uuid' => 'bbbb-2', 'is_bedrock' => true]);
    }

    public function test_sending_the_same_players_again_never_duplicates_them(): void
    {
        $players = [['uuid' => 'aaaa-1', 'name' => 'NalaBlu', 'bedrock' => false]];

        $this->sendToWebBridge('players', $this->playersPayload(1, 1, $players))->assertOk();
        $this->sendToWebBridge('players', $this->playersPayload(1, 1, [['uuid' => 'aaaa-1', 'name' => 'NalaBlu_New', 'bedrock' => false]]))->assertOk();

        $this->assertSame(1, MinecraftPlayer::query()->count());
        $this->assertSame('NalaBlu_New', MinecraftPlayer::query()->sole()->name);
    }

    public function test_a_name_taken_by_another_uuid_is_released_from_the_old_one(): void
    {
        MinecraftPlayer::factory()->create(['uuid' => 'old-uuid', 'name' => 'Steve']);

        MinecraftPlayer::upsertFromPlugin(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole(), [['uuid' => 'new-uuid', 'name' => 'steve', 'bedrock' => false]], isFullSync: true);

        $this->assertNull(MinecraftPlayer::query()->where('uuid', 'old-uuid')->value('name_lower'));
        $this->assertSame('new-uuid', MinecraftPlayer::findByName(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole(), 'STEVE')->uuid);
    }

    public function test_status_push_records_online_players_as_known(): void
    {
        $this->sendToWebBridge('status', [
            'version' => 1, 'type' => 'status', 'timestamp' => time(), 'online' => 1,
            'players' => [['uuid' => 'cccc-3', 'name' => 'BaruJoin', 'bedrock' => false, 'rank' => null]],
        ])->assertOk();

        $player = MinecraftPlayer::findByName(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole(), 'barujoin');
        $this->assertNotNull($player);
        $this->assertTrue($player->last_seen_at->isToday());
    }

    public function test_players_payload_with_a_wrong_mode_is_rejected(): void
    {
        $this->sendToWebBridge('players', [...$this->playersPayload(1, 1, []), 'mode' => 'join'])->assertUnprocessable();
    }

    public function test_any_valid_nickname_is_accepted_before_the_first_full_sync(): void
    {
        $this->post(route('server.store.access'), ['edition' => 'java', 'nickname' => 'SiapaSaja'])
            ->assertRedirect(route('server.store'))
            ->assertSessionHasNoErrors();
    }

    public function test_known_nickname_is_accepted_with_the_spelling_from_the_server(): void
    {
        $this->enableEnforcement();
        MinecraftPlayer::factory()->create(['uuid' => 'aaaa-1', 'name' => 'NalaBlu']);

        $this->post(route('server.store.access'), ['edition' => 'java', 'nickname' => 'nalablu'])
            ->assertRedirect(route('server.store'))
            ->assertSessionHas(StoreAccessController::SESSION_KEY, ['name' => 'NalaBlu', 'edition' => 'java', 'uuid' => 'aaaa-1']);

        $this->assertDatabaseHas('players', ['name' => 'NalaBlu', 'minecraft_uuid' => 'aaaa-1']);
    }

    public function test_unknown_nickname_is_blocked(): void
    {
        $this->enableEnforcement();

        $this->post(route('server.store.access'), ['edition' => 'java', 'nickname' => 'BelumPernah'])
            ->assertSessionHasErrors(['nickname' => 'Nickname belum pernah join EvertaleMC. Kalau baru pertama kali join, tunggu 1 menit lalu coba lagi.'])
            ->assertSessionMissing(StoreAccessController::SESSION_KEY);

        $this->assertDatabaseCount('players', 0);
    }

    public function test_bedrock_nickname_gets_the_floodgate_dot_and_wrong_edition_is_explained(): void
    {
        $this->enableEnforcement();
        MinecraftPlayer::factory()->bedrock()->create(['uuid' => 'bbbb-2', 'name' => '.chesiremate']);

        $this->post(route('server.store.access'), ['edition' => 'java', 'nickname' => 'chesiremate'])
            ->assertSessionHasErrors(['nickname' => 'Nickname ini terdaftar sebagai pemain Bedrock. Pilih Bedrock lalu coba lagi.']);

        $this->post(route('server.store.access'), ['edition' => 'bedrock', 'nickname' => 'ChesireMate'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas(StoreAccessController::SESSION_KEY.'.name', '.chesiremate');
    }

    public function test_java_player_choosing_bedrock_is_told_to_pick_java(): void
    {
        $this->enableEnforcement();
        MinecraftPlayer::factory()->create(['name' => '.Odd']);

        $this->post(route('server.store.access'), ['edition' => 'bedrock', 'nickname' => 'Odd'])
            ->assertSessionHasErrors(['nickname' => 'Nickname ini terdaftar sebagai pemain Java. Pilih Java lalu coba lagi.']);
    }

    public function test_existing_player_with_different_casing_is_linked_and_keeps_its_orders(): void
    {
        $this->enableEnforcement();
        $wallet = Player::factory()->create(['name' => 'nalablu', 'edition' => 'java']);
        $order = Order::factory()->for($wallet)->create();
        MinecraftPlayer::factory()->create(['uuid' => 'aaaa-1', 'name' => 'NalaBlu']);

        $this->post(route('server.store.access'), ['edition' => 'java', 'nickname' => 'NALABLU'])->assertSessionHasNoErrors();

        $wallet->refresh();
        $this->assertSame('NalaBlu', $wallet->name);
        $this->assertSame('aaaa-1', $wallet->minecraft_uuid);
        $this->assertTrue($order->refresh()->player->is($wallet));
        $this->assertDatabaseCount('players', 1);
    }

    public function test_player_linked_to_an_old_uuid_moves_to_the_new_uuid_of_the_same_nickname(): void
    {
        $this->enableEnforcement();
        $wallet = Player::factory()->create(['name' => 'chesterday', 'edition' => 'java', 'minecraft_uuid' => 'uuid-lama']);
        MinecraftPlayer::factory()->create(['uuid' => 'uuid-lama', 'name' => 'chesterday', 'name_lower' => null]);
        MinecraftPlayer::factory()->create(['uuid' => 'uuid-baru', 'name' => 'chesterday']);

        $this->post(route('server.store.access'), ['edition' => 'java', 'nickname' => 'chesterday'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('server.store'));

        $wallet->refresh();
        $this->assertSame('uuid-baru', $wallet->minecraft_uuid);
        $this->assertDatabaseCount('players', 1);
    }

    public function test_purchase_asks_for_the_nickname_again_when_the_session_is_not_linked_to_a_known_player(): void
    {
        $this->enableEnforcement();
        $category = ProductCategory::factory()->for(Server::query()->where('slug', 'evertalemc')->sole())->create(['slug' => 'tags']);
        $product = Product::factory()->for($category, 'category')->create(['slug' => 'santuy', 'price' => 10_000]);
        $player = Player::factory()->create(['name' => 'LamaSekali', 'edition' => 'java']);

        $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => 'java']])
            ->post(route('server.store.purchase', ['tags', 'santuy']))
            ->assertRedirect(route('server.store'))
            ->assertSessionHasErrors('nickname')
            ->assertSessionMissing(StoreAccessController::SESSION_KEY);

        $this->assertDatabaseCount('orders', 0);
        $this->assertNotNull($product);
    }

    private function enableEnforcement(): void
    {
        app(MinecraftPlayerDirectory::class)->markFullSyncComplete(Server::query()->where('slug', Server::PRIMARY_SLUG)->sole());
    }

    /**
     * @param  list<array<string, mixed>>  $players
     * @return array<string, mixed>
     */
    private function playersPayload(int $index, int $total, array $players): array
    {
        return [
            'version' => 1,
            'type' => 'players',
            'timestamp' => time(),
            'mode' => 'full',
            'syncId' => 'abc123',
            'batch' => ['index' => $index, 'total' => $total],
            'players' => $players,
        ];
    }
}
