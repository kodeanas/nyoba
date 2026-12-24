<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\MinecraftPlayer;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Player;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\Models\User;
use App\Models\WebBridgeSnapshot;
use App\Services\MinecraftPlayerDirectory;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SendsWebBridgeRequests;
use Tests\TestCase;

class MultiServerTest extends TestCase
{
    use RefreshDatabase;
    use SendsWebBridgeRequests;

    private const JACKALS_SECRET = 'rahasia-jackals';

    private const JACKALS_STORE_SECRET = 'rahasia-jackals-store';

    private Server $evertale;

    private Server $jackals;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureWebBridgeSecret();
        $this->seed(ServerSeeder::class);

        $this->evertale = Server::query()->where('slug', 'evertalemc')->sole();
        $this->jackals = Server::query()->where('slug', 'jackalsid')->sole();
    }

    public function test_coming_soon_server_is_hidden_from_visitors_but_admins_can_prepare_it(): void
    {
        $this->get('/jackalsid')->assertNotFound();
        $this->get('/jackalsid/store')->assertNotFound();
        $this->get('/servertidakada')->assertNotFound();
        $this->get(route('landing'))->assertDontSee('href="'.url('/jackalsid').'"', false);

        $this->actingAs(User::factory()->create())
            ->get('/jackalsid')
            ->assertOk()
            ->assertSee('JackalsID masih Coming Soon');
    }

    public function test_opening_a_server_from_the_panel_publishes_its_own_website(): void
    {
        $this->jackals->update(['is_coming_soon' => false]);
        $jackalsRank = ProductCategory::factory()->for($this->jackals)->create(['name' => 'Rank Jackals', 'slug' => 'rank']);
        Product::factory()->for($jackalsRank, 'category')->create(['name' => 'Alpha', 'slug' => 'alpha']);
        $evertaleRank = ProductCategory::factory()->for($this->evertale)->create(['name' => 'Rank Evertale', 'slug' => 'rank']);
        Product::factory()->for($evertaleRank, 'category')->create(['name' => 'Noctis', 'slug' => 'noctis']);

        $this->get(route('landing'))->assertSee('href="'.url('/jackalsid').'"', false);

        $this->get('/jackalsid')
            ->assertOk()
            ->assertSee('<title>Beranda — JackalsID</title>', false)
            ->assertSee('href="'.url('/jackalsid/store').'"', false)
            ->assertDontSee('href="'.url('/evertalemc/store').'"', false);

        $player = Player::factory()->create(['name' => 'NalaBlu']);
        $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]])
            ->get('/jackalsid/store/rank')
            ->assertOk()
            ->assertSee('Alpha')
            ->assertDontSee('Noctis');

        $this->get('/jackalsid/store/rank/noctis')->assertNotFound();
    }

    public function test_plugin_data_is_stored_for_the_server_that_owns_the_secret(): void
    {
        $this->jackals->update(['is_coming_soon' => false, 'webbridge_secret' => self::JACKALS_SECRET]);

        $this->sendToWebBridge('status', $this->statusPayload(online: 7, playerName: 'JackalOnly'), self::JACKALS_SECRET)->assertOk();
        $this->sendToWebBridge('status', $this->statusPayload(online: 3, playerName: 'EverOnly'))->assertOk();

        $this->assertSame(7, WebBridgeSnapshot::query()->where('server_id', $this->jackals->id)->sole()->payload['online']);
        $this->assertSame(3, WebBridgeSnapshot::query()->where('server_id', $this->evertale->id)->sole()->payload['online']);
        $this->assertNotNull(MinecraftPlayer::findByName($this->jackals, 'JackalOnly'));
        $this->assertNull(MinecraftPlayer::findByName($this->evertale, 'JackalOnly'));

        $this->get('/jackalsid')->assertSee('7 online');
        $this->get('/evertalemc')->assertSee('3 online');
    }

    public function test_a_secret_of_a_server_without_its_own_secret_is_rejected(): void
    {
        $this->sendToWebBridge('status', $this->statusPayload(online: 1, playerName: 'Siapa'), 'secret-tebakan')->assertUnauthorized();

        $this->assertDatabaseCount('webbridge_snapshots', 0);
    }

    public function test_delivery_plugin_only_receives_and_reports_orders_of_its_own_server(): void
    {
        $this->jackals->update(['webbridge_store_secret' => self::JACKALS_STORE_SECRET]);
        $jackalsDelivery = OrderDelivery::factory()->for(Order::factory()->for($this->jackals))->create();
        $evertaleDelivery = OrderDelivery::factory()->for(Order::factory()->for($this->evertale))->create();

        $this->sendToWebBridge('deliveries/pull', ['version' => 1, 'type' => 'deliveries.pull', 'timestamp' => time(), 'online' => []], self::JACKALS_STORE_SECRET)
            ->assertOk()
            ->assertJsonCount(1, 'deliveries')
            ->assertJsonPath('deliveries.0.id', $jackalsDelivery->public_id);

        $this->sendToWebBridge('deliveries/ack', [
            'version' => 1, 'type' => 'deliveries.ack', 'timestamp' => time(),
            'results' => [['id' => $evertaleDelivery->public_id, 'success' => true]],
        ], self::JACKALS_STORE_SECRET)->assertOk()->assertJson(['accepted' => 0]);

        $this->assertSame($evertaleDelivery->status, $evertaleDelivery->fresh()->status);
    }

    public function test_nickname_check_of_one_server_does_not_block_another_server(): void
    {
        $this->jackals->update(['is_coming_soon' => false]);
        app(MinecraftPlayerDirectory::class)->markFullSyncComplete($this->evertale);

        $this->post('/jackalsid/store/masuk', ['nickname' => 'BelumAdaDiMana', 'edition' => 'java'])
            ->assertRedirect('/jackalsid/store')
            ->assertSessionHasNoErrors();

        $this->post('/evertalemc/store/masuk', ['nickname' => 'BelumAdaDiMana', 'edition' => 'java'])
            ->assertSessionHasErrors(['nickname' => 'Nickname belum pernah join EvertaleMC. Kalau baru pertama kali join, tunggu 1 menit lalu coba lagi.']);
    }

    public function test_admin_creates_a_plugin_secret_for_the_server_being_managed(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('admin.server.update'), ['server_id' => $this->jackals->id]);

        $this->get(route('admin.server-status'))
            ->assertOk()
            ->assertSee('Data JackalsID dari plugin')
            ->assertSee('Belum dibuat, jadi semua kiriman status');

        $this->post(route('admin.server-status.secret'), ['plugin' => 'statistic'])
            ->assertRedirect(route('admin.server-status').'#pengaturan-plugin');

        $secret = $this->jackals->fresh()->webbridge_secret;
        $this->assertSame(48, strlen($secret));
        $this->assertNotSame($secret, $this->jackals->fresh()->getRawOriginal('webbridge_secret'));
        $this->get(route('admin.server-status'))->assertSee($secret);
        $this->sendToWebBridge('status', $this->statusPayload(online: 2, playerName: 'Alpha'), $secret)->assertOk();
    }

    public function test_environment_secret_of_the_primary_server_cannot_be_replaced_from_the_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('admin.server.update'), ['server_id' => $this->evertale->id]);

        $this->get(route('admin.server-status'))
            ->assertOk()
            ->assertSee('Memakai <code class="font-mono">WEBBRIDGE_SECRET</code>', false)
            ->assertDontSee('Buat secret');

        $this->post(route('admin.server-status.secret'), ['plugin' => 'statistic'])
            ->assertSessionHasErrors('plugin');
        $this->post(route('admin.server-status.secret'), ['plugin' => 'store'])
            ->assertSessionHasErrors('plugin');

        $this->assertNull($this->evertale->fresh()->webbridge_secret);
        $this->assertNull($this->evertale->fresh()->webbridge_store_secret);
        $this->sendToWebBridge('status', $this->statusPayload(online: 4, playerName: 'Tetap'))->assertOk();
    }

    public function test_health_endpoint_is_not_taken_over_by_the_server_routes(): void
    {
        $this->get('/up')->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(int $online, string $playerName): array
    {
        return [
            'version' => 1,
            'type' => 'status',
            'timestamp' => time(),
            'online' => $online,
            'maxPlayers' => 100,
            'players' => [['uuid' => strtolower($playerName).'-uuid', 'name' => $playerName, 'bedrock' => false, 'rank' => null]],
        ];
    }
}
