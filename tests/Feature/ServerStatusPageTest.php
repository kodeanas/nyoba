<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebBridgeSnapshot;
use App\Services\ServerStatus;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServerStatusPageTest extends TestCase
{
    use RefreshDatabase;

    private const TEXTURE_ID = '1a4af718455d4aab528e7a61f86fa25e6a369d1768dcb13f7df319a713eb810b';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ServerSeeder::class);
    }

    public function test_status_page_lists_online_players_with_rank_and_hides_performance(): void
    {
        $this->storeStatus();
        $this->storeEconomy();

        $this->get(route('evertalemc.status'))
            ->assertOk()
            ->assertSee('Online')
            ->assertSeeInOrder(['Steve', '.chesiremate'])
            ->assertSee('Bedrock')
            ->assertSee(asset('images/ranks/owner-prefix.png'))
            ->assertSee('<span style="color:#55ff55">[Builder]</span>', false)
            ->assertSee(route('player-heads.show', self::TEXTURE_ID))
            ->assertSee(asset(ServerStatus::DEFAULT_HEAD_PATH))
            ->assertSee('$50.000')
            ->assertSee('$1.250.000')
            ->assertDontSee('19.98')
            ->assertDontSee('1.234');
    }

    public function test_server_is_offline_three_minutes_after_the_last_status(): void
    {
        $this->storeStatus();
        $this->travel(ServerStatus::OFFLINE_AFTER_SECONDS + 1)->seconds();

        $this->get(route('evertalemc.status'))
            ->assertOk()
            ->assertSee('Offline')
            ->assertSee('terakhir terlihat')
            ->assertDontSee('.chesiremate');

        $this->get(route('evertalemc.home'))->assertSee('Server Offline');
    }

    public function test_empty_state_before_the_plugin_sends_anything(): void
    {
        $this->get(route('evertalemc.status'))->assertOk()->assertSee('Data server belum tersedia');
        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSee('Server Offline')
            ->assertSee('Data Top Balance belum tersedia')
            ->assertSee('Data Vote Party belum tersedia');
    }

    public function test_home_uses_real_online_count_vote_party_and_top_balance(): void
    {
        $this->storeStatus();
        $this->storeEconomy();

        $response = $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSee('Online')
            ->assertSee('37')
            ->assertSee('/ 50 vote', false)
            ->assertSeeInOrder(['Top Balance', 'Steve', '$50.000', 'Alex']);

        $this->assertDoesNotShowDummyOnlineCount($response->getContent());
    }

    public function test_landing_and_store_show_the_real_online_count(): void
    {
        $this->storeStatus(online: 42);

        $this->get(route('landing'))->assertOk()->assertSee('42 pemain online');
        $store = $this->get(route('evertalemc.store'))->assertOk()->assertSee('pemain online');
        $this->assertDoesNotShowDummyOnlineCount($store->getContent());
    }

    /**
     * Angka contoh lama "128" tidak boleh muncul. Dicek sebagai angka utuh supaya hash nama file aset (mis. "a12897") tidak ikut terhitung.
     */
    private function assertDoesNotShowDummyOnlineCount(string $html): void
    {
        $this->assertDoesNotMatchRegularExpression('/\b128\b/', strip_tags($html));
    }

    public function test_admin_status_page_shows_performance_and_plugin_settings(): void
    {
        $this->actingAs(User::factory()->create());
        config(['services.webbridge.secret' => 'rahasia']);
        $this->storeStatus();

        $this->get(route('admin.server-status'))
            ->assertOk()
            ->assertSee('19.98')
            ->assertSee('12.4 ms')
            ->assertSee('1 hari')
            ->assertSee(url('/api/webbridge'))
            ->assertSee('Lancar')
            ->assertSee('Belum pernah');
    }

    public function test_player_head_is_cut_from_the_skin_texture_and_cached(): void
    {
        Storage::fake('public');
        Http::fake(['textures.minecraft.net/*' => Http::response($this->fakeSkinPng(), 200, ['Content-Type' => 'image/png'])]);

        $this->get(route('player-heads.show', self::TEXTURE_ID))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $path = ServerStatus::PLAYER_HEAD_DIRECTORY.'/'.self::TEXTURE_ID.'.png';
        Storage::disk('public')->assertExists($path);

        $head = imagecreatefromstring(Storage::disk('public')->get($path));
        $this->assertSame([8, 8], [imagesx($head), imagesy($head)]);
        $this->assertSame(0xFF0000, imagecolorat($head, 0, 0) & 0xFFFFFF, 'Wajah diambil dari area (8,8).');
        $this->assertSame(0x0000FF, imagecolorat($head, 4, 4) & 0xFFFFFF, 'Layer topi menimpa wajah.');

        $this->get(route('player-heads.show', self::TEXTURE_ID))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_player_head_falls_back_to_the_default_head_when_the_skin_cannot_be_read(): void
    {
        Storage::fake('public');
        Http::fake(['textures.minecraft.net/*' => Http::response('bukan gambar')]);

        $this->get(route('player-heads.show', self::TEXTURE_ID))->assertRedirect(asset(ServerStatus::DEFAULT_HEAD_PATH));
    }

    public function test_only_mojang_texture_urls_are_used_for_avatars(): void
    {
        $this->assertSame(self::TEXTURE_ID, ServerStatus::textureIdFromSkinUrl('http://textures.minecraft.net/texture/'.self::TEXTURE_ID));
        $this->assertNull(ServerStatus::textureIdFromSkinUrl('https://evil.example/texture/'.self::TEXTURE_ID));
        $this->assertNull(ServerStatus::textureIdFromSkinUrl(null));

        $this->get('/kepala-pemain/../../etc/passwd')->assertNotFound();
    }

    private function storeStatus(int $online = 2): void
    {
        WebBridgeSnapshot::record(WebBridgeSnapshot::TYPE_STATUS, [
            'version' => 1,
            'type' => 'status',
            'timestamp' => time(),
            'online' => $online,
            'maxPlayers' => 100,
            'performance' => ['tps' => 19.98, 'mspt' => 12.4, 'uptimeSeconds' => 90000],
            'voteparty' => ['current' => 37, 'required' => 50],
            'players' => [
                [
                    'name' => 'Steve',
                    'rank' => ['group' => 'owner', 'weight' => 100, 'prefixRaw' => '&6[OWNER] '],
                    'bedrock' => false,
                    'skin' => 'http://textures.minecraft.net/texture/'.self::TEXTURE_ID,
                    'balance' => 1234.5,
                ],
                [
                    'name' => '.chesiremate',
                    'rank' => ['group' => 'builder-tanpa-gambar', 'weight' => 10, 'prefixRaw' => '&a[Builder]'],
                    'bedrock' => true,
                    'xuid' => '2535428652',
                    'skin' => null,
                    'balance' => null,
                ],
            ],
        ], time());
    }

    private function storeEconomy(): void
    {
        WebBridgeSnapshot::record(WebBridgeSnapshot::TYPE_ECONOMY, [
            'version' => 1,
            'type' => 'economy',
            'timestamp' => time(),
            'economy' => [
                'total' => 1250000.0,
                'top' => [
                    ['name' => 'Steve', 'balance' => 50000.0, 'rankGroup' => 'owner'],
                    ['name' => 'Alex', 'balance' => 42000.0, 'rankGroup' => null],
                ],
            ],
            'meta' => ['lastResyncAt' => 1764550000, 'cacheEntries' => 512],
        ], time());
    }

    /**
     * Skin 64×64: area wajah (8,8) merah, layer topi (40,8) transparan kecuali satu piksel biru di (44,12).
     */
    private function fakeSkinPng(): string
    {
        $skin = imagecreatetruecolor(64, 64);
        imagesavealpha($skin, true);
        imagealphablending($skin, false);
        imagefill($skin, 0, 0, imagecolorallocatealpha($skin, 0, 0, 0, 127));
        imagefilledrectangle($skin, 8, 8, 15, 15, imagecolorallocate($skin, 255, 0, 0));
        imagesetpixel($skin, 44, 12, imagecolorallocate($skin, 0, 0, 255));

        ob_start();
        imagepng($skin);

        return (string) ob_get_clean();
    }
}
