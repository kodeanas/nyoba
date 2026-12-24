<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\WebBridgeSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebBridgeTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'rahasia-plugin';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.webbridge.secret' => self::SECRET]);
        Server::factory()->create(['slug' => Server::PRIMARY_SLUG, 'name' => 'EvertaleMC']);
    }

    public function test_signature_matches_the_example_in_the_plugin_brief(): void
    {
        $this->assertSame(
            '6c6546b407b717ea3714eae05e93fb233e0aac813ccb38a1691aa1a076b5f778',
            hash_hmac('sha256', '1764600000.{"a":1}', 'rahasia'),
        );
    }

    public function test_signed_status_payload_is_stored(): void
    {
        $this->sendSigned('status', $this->statusPayload())
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => true]);

        $snapshot = WebBridgeSnapshot::query()->where('type', WebBridgeSnapshot::TYPE_STATUS)->firstOrFail();
        $this->assertSame(2, $snapshot->payload['online']);
        $this->assertSame('Steve', $snapshot->payload['players'][0]['name']);
    }

    public function test_signed_economy_payload_is_stored(): void
    {
        $this->sendSigned('economy', $this->economyPayload())->assertOk();

        $this->assertSame(1250000.0, (float) WebBridgeSnapshot::query()->where('type', 'economy')->firstOrFail()->payload['economy']['total']);
    }

    public function test_wrong_signature_is_rejected(): void
    {
        $this->sendSigned('status', $this->statusPayload(), signature: str_repeat('a', 64))->assertUnauthorized();

        $this->assertDatabaseCount('webbridge_snapshots', 0);
    }

    public function test_missing_headers_are_rejected(): void
    {
        $this->call('POST', '/api/webbridge/status', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($this->statusPayload()))
            ->assertUnauthorized();
    }

    public function test_timestamp_older_than_five_minutes_is_rejected(): void
    {
        $this->sendSigned('status', $this->statusPayload(), timestamp: time() - 301)->assertUnauthorized();
    }

    public function test_the_same_signed_request_cannot_be_replayed(): void
    {
        $body = json_encode($this->statusPayload());
        $timestamp = time();

        $this->sendRaw('status', $body, $timestamp)->assertOk();
        $this->sendRaw('status', $body, $timestamp)->assertStatus(409);
    }

    public function test_unknown_version_is_rejected_and_logged(): void
    {
        Log::spy();

        $this->sendSigned('status', [...$this->statusPayload(), 'version' => 2])
            ->assertUnprocessable()
            ->assertJson(['message' => 'unsupported version']);

        Log::shouldHaveReceived('warning')->once()->with('Kiriman webbridge ditolak', ['server' => Server::PRIMARY_SLUG, 'type' => 'status', 'reason' => 'unsupported version']);
    }

    public function test_status_with_loosely_formatted_optional_fields_is_still_accepted(): void
    {
        $payload = $this->statusPayload();
        $payload['performance'] = ['tps' => '19.5', 'mspt' => null, 'uptimeSeconds' => 86400.0];
        $payload['voteparty'] = ['current' => 12.0, 'required' => null];
        $payload['players'][0]['rank'] = ['group' => 'owner', 'weight' => 100.5, 'prefixRaw' => str_repeat('<gradient:#ff0000:#00ff00>', 40).'OWNER'];
        $payload['players'][0]['bedrock'] = 'false';
        $payload['players'][1]['skin'] = ['bukan' => 'string'];

        $this->sendSigned('status', $payload)->assertOk()->assertJson(['stored' => true]);
        $this->app->forgetScopedInstances();

        $this->getJson('/api/server/status')
            ->assertJsonPath('data.online', true)
            ->assertJsonPath('data.players.online', 2)
            ->assertJsonPath('data.players.list.0.bedrock', false)
            ->assertJsonPath('data.voteParty', null);
    }

    public function test_payload_type_must_match_the_endpoint(): void
    {
        $this->sendSigned('economy', $this->statusPayload())->assertUnprocessable();
    }

    public function test_older_payload_does_not_overwrite_a_newer_one(): void
    {
        $this->sendSigned('status', [...$this->statusPayload(), 'timestamp' => 1764600100, 'online' => 5])->assertOk();

        $this->sendSigned('status', [...$this->statusPayload(), 'timestamp' => 1764600000, 'online' => 1])
            ->assertOk()
            ->assertJson(['stored' => false]);

        $this->assertSame(5, WebBridgeSnapshot::query()->where('type', 'status')->firstOrFail()->payload['online']);
    }

    public function test_gzip_body_is_verified_before_it_is_decompressed(): void
    {
        $compressed = gzencode(json_encode($this->statusPayload()));

        $this->sendRaw('status', $compressed, time(), ['HTTP_CONTENT_ENCODING' => 'gzip'])->assertOk();

        $this->assertDatabaseHas('webbridge_snapshots', ['type' => 'status']);
    }

    public function test_requests_are_refused_when_the_secret_is_not_configured(): void
    {
        config(['services.webbridge.secret' => null]);

        $this->sendSigned('status', $this->statusPayload())->assertServiceUnavailable();
    }

    public function test_health_reports_freshness_without_leaking_data(): void
    {
        $this->getJson('/api/webbridge/health')
            ->assertOk()
            ->assertExactJson([
                'status' => ['lastReceivedAt' => null, 'stale' => true],
                'economy' => ['lastReceivedAt' => null, 'stale' => true],
            ]);

        $this->sendSigned('status', $this->statusPayload());
        $this->app->forgetScopedInstances();

        $this->getJson('/api/webbridge/health')
            ->assertJsonPath('status.stale', false)
            ->assertJsonPath('economy.stale', true)
            ->assertDontSee('Steve');
    }

    public function test_public_api_hides_player_balances_and_xuid(): void
    {
        $this->sendSigned('status', $this->statusPayload());
        $this->sendSigned('economy', $this->economyPayload());

        $this->getJson('/api/server/status')
            ->assertOk()
            ->assertJsonPath('data.online', true)
            ->assertJsonPath('data.players.online', 2)
            ->assertJsonPath('data.players.list.0.name', 'Steve')
            ->assertJsonPath('data.voteParty', ['current' => 37, 'required' => 50])
            ->assertDontSee('1234.5')
            ->assertDontSee('2535428652')
            ->assertDontSee('tps');

        $this->getJson('/api/server/economy')
            ->assertOk()
            ->assertJsonPath('data.top.0.name', 'Steve')
            ->assertJsonPath('data.stale', false);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(): array
    {
        return [
            'version' => 1,
            'type' => 'status',
            'timestamp' => time(),
            'online' => 2,
            'maxPlayers' => 100,
            'performance' => ['tps' => 19.98, 'mspt' => 12.4, 'uptimeSeconds' => 86400],
            'voteparty' => ['current' => 37, 'required' => 50],
            'players' => [
                [
                    'uuid' => '8667ba71-b85a-4004-af54-457a9734eed7',
                    'name' => 'Steve',
                    'rank' => ['group' => 'owner', 'weight' => 100, 'prefixRaw' => '&6[OWNER] '],
                    'bedrock' => false,
                    'xuid' => null,
                    'skin' => 'http://textures.minecraft.net/texture/1a4af718455d4aab528e7a61f86fa25e6a369d1768dcb13f7df319a713eb810b',
                    'balance' => 1234.5,
                ],
                [
                    'uuid' => '00000000-0000-0000-0009-01f64f65c7c3',
                    'name' => '.chesiremate',
                    'rank' => null,
                    'bedrock' => true,
                    'xuid' => '2535428652',
                    'skin' => null,
                    'balance' => null,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function economyPayload(): array
    {
        return [
            'version' => 1,
            'type' => 'economy',
            'timestamp' => time(),
            'economy' => [
                'total' => 1250000.0,
                'top' => [
                    ['uuid' => 'a', 'name' => 'Steve', 'balance' => 50000.0, 'rankGroup' => 'owner'],
                    ['uuid' => 'b', 'name' => 'Alex', 'balance' => 42000.0, 'rankGroup' => null],
                ],
            ],
            'meta' => ['lastResyncAt' => 1764550000, 'cacheEntries' => 512],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendSigned(string $type, array $payload, ?int $timestamp = null, ?string $signature = null): TestResponse
    {
        return $this->sendRaw($type, json_encode($payload), $timestamp ?? time(), [], $signature);
    }

    /**
     * @param  array<string, string>  $extraServer
     */
    private function sendRaw(string $type, string $body, int $timestamp, array $extraServer = [], ?string $signature = null): TestResponse
    {
        return $this->call('POST', '/api/webbridge/'.$type, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_USER_AGENT' => 'EvertaleWebStatistic',
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_SIGNATURE' => $signature ?? hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET),
            ...$extraServer,
        ], $body);
    }
}
