<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreAccessController;
use App\Models\Order;
use App\Models\Player;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mode maintenance keseluruhan & per server.
 */
class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ServerSeeder::class);
        $this->evertale = Server::query()->where('slug', 'evertalemc')->sole();
    }

    public function test_network_maintenance_closes_every_public_page_with_its_message(): void
    {
        $this->enableNetworkMaintenance('Kami sedang update Season 4.', '20:00 WIB');

        foreach ([route('landing'), route('server.home'), route('server.store'), route('server.news.index')] as $url) {
            $this->get($url)
                ->assertServiceUnavailable()
                ->assertSee('Sedang dalam perbaikan')
                ->assertSee('Kami sedang update Season 4.')
                ->assertSee('20:00 WIB');
        }
    }

    public function test_network_maintenance_falls_back_to_a_default_message(): void
    {
        $this->enableNetworkMaintenance();

        $this->get(route('landing'))
            ->assertServiceUnavailable()
            ->assertSee('Website Evertale Network sedang dalam perbaikan')
            ->assertDontSee('Perkiraan selesai');
    }

    public function test_server_maintenance_closes_only_that_server_and_marks_its_landing_card(): void
    {
        $this->evertale->update(['is_maintenance' => true, 'maintenance_message' => 'Pindah mesin baru.', 'maintenance_until' => 'Besok pagi']);

        $this->get(route('server.store'))
            ->assertServiceUnavailable()
            ->assertSee('Pindah mesin baru.')
            ->assertSee('Besok pagi')
            ->assertSee('alt="EvertaleMC"', false);

        $this->get(route('landing'))
            ->assertOk()
            ->assertSeeInOrder(['EvertaleMC', 'Maintenance']);
    }

    public function test_purchases_are_blocked_but_order_pages_and_payment_callbacks_keep_working(): void
    {
        $this->enableNetworkMaintenance();
        $player = Player::factory()->create(['name' => 'Panda']);
        $order = Order::factory()->for($player)->create();
        $session = [StoreAccessController::SESSION_KEY => ['name' => 'Panda', 'edition' => $player->edition]];

        $this->withSession($session)->post(route('server.store.purchase', ['tags', 'apa-saja']))->assertServiceUnavailable();
        $this->withSession($session)->get(route('server.orders.index'))->assertOk()->assertSee($order->code);
        $this->withSession($session)->get(route('server.orders.show', ['server' => $order->server, 'order' => $order]))->assertOk();
        $this->postJson(route('midtrans.notification'), ['order_id' => 'EVT-X'])->assertForbidden();
    }

    public function test_logged_in_admin_still_sees_the_site_with_a_notice(): void
    {
        $this->enableNetworkMaintenance();
        $this->actingAs(User::factory()->create());

        $this->get(route('landing'))->assertOk()->assertSee('Mode maintenance keseluruhan aktif');
        $this->get(route('server.home'))->assertOk()->assertSee('Mode maintenance keseluruhan aktif');
        $this->get(route('admin.settings', ['tab' => 'maintenance']))->assertOk()->assertSee('Aktifkan maintenance keseluruhan');
    }

    public function test_admin_turns_network_maintenance_on_and_off(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.settings.update'), [
            'tab' => 'maintenance', 'maintenance_enabled' => '1', 'maintenance_message' => 'Update besar.', 'maintenance_until' => '21:00 WIB',
        ])->assertRedirect(route('admin.settings', ['tab' => 'maintenance']));

        $this->assertSame(['1', 'Update besar.', '21:00 WIB'], [
            Setting::get(Setting::MAINTENANCE_ENABLED), Setting::get(Setting::MAINTENANCE_MESSAGE), Setting::get(Setting::MAINTENANCE_UNTIL),
        ]);

        $this->put(route('admin.settings.update'), ['tab' => 'maintenance', 'maintenance_enabled' => '0', 'maintenance_message' => '', 'maintenance_until' => '']);

        $this->assertSame('0', Setting::get(Setting::MAINTENANCE_ENABLED));
        auth()->logout();
        $this->get(route('landing'))->assertOk();
    }

    public function test_admin_turns_server_maintenance_on_from_the_server_card(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.settings.servers.update', $this->evertale), [
            'name' => 'EvertaleMC', 'address' => $this->evertale->address,
            'is_maintenance' => '1', 'maintenance_message' => 'Pindah mesin baru.', 'maintenance_until' => '',
        ])->assertSessionHasNoErrors();

        $this->evertale->refresh();
        $this->assertTrue($this->evertale->is_maintenance);
        $this->assertSame(['Pindah mesin baru.', null], [$this->evertale->maintenance_message, $this->evertale->maintenance_until]);
        $this->get(route('admin.settings', ['tab' => 'server']))->assertSee('Maintenance');
    }

    private function enableNetworkMaintenance(?string $message = null, ?string $until = null): void
    {
        Setting::put(Setting::MAINTENANCE_ENABLED, '1');
        Setting::put(Setting::MAINTENANCE_MESSAGE, $message);
        Setting::put(Setting::MAINTENANCE_UNTIL, $until);
    }
}
