<?php

namespace Tests\Feature;

use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/ip', fn () => request()->ip());
    }

    public function test_visitor_ip_is_read_from_cloudflare(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.124', 'HTTP_X_FORWARDED_FOR' => '36.68.10.20, 162.158.1.5'])
            ->get('/_test/ip')
            ->assertSeeText('36.68.10.20');
    }

    public function test_forged_forwarded_header_from_outside_cloudflare_is_ignored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.124', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 36.68.10.20'])
            ->get('/_test/ip')
            ->assertSeeText('36.68.10.20');
    }

    public function test_each_feature_has_its_own_limit(): void
    {
        Http::fake(['textures.minecraft.net/*' => Http::response('', 404)]);
        $this->seed(ServerSeeder::class);

        foreach (range(1, 25) as $attempt) {
            $this->get(route('player-heads.show', str_repeat('a', 64)));
        }

        $this->post(route('evertalemc.store.access'), ['edition' => 'java', 'nickname' => 'Panda'])
            ->assertStatus(302);
    }

    public function test_store_access_is_limited_per_visitor(): void
    {
        $this->seed(ServerSeeder::class);
        $visitor = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.124', 'HTTP_X_FORWARDED_FOR' => $ip]);

        foreach (range(1, 20) as $attempt) {
            $visitor('36.68.10.20')->post(route('evertalemc.store.access'), ['edition' => 'java', 'nickname' => 'Panda']);
        }

        $visitor('36.68.10.20')->post(route('evertalemc.store.access'), ['edition' => 'java', 'nickname' => 'Panda'])->assertTooManyRequests();
        $visitor('36.68.99.99')->post(route('evertalemc.store.access'), ['edition' => 'java', 'nickname' => 'Panda'])->assertStatus(302);
    }
}
