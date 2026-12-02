<?php

namespace Tests\Feature;

use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ServerSeeder::class);
        config(['admin.username' => 'admin', 'admin.password' => 'rahasia-panjang']);
    }

    public function test_admin_panel_asks_for_basic_auth_when_a_password_is_set(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="Evertale Admin", charset="UTF-8"');
    }

    public function test_correct_credentials_open_the_admin_panel(): void
    {
        $this->withBasicAuth('admin', 'rahasia-panjang')
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    public function test_wrong_password_is_rejected_and_repeated_failures_are_locked_out(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->withBasicAuth('admin', 'salah')->get(route('admin.dashboard'))->assertUnauthorized();
        }

        $this->withBasicAuth('admin', 'rahasia-panjang')
            ->get(route('admin.dashboard'))
            ->assertTooManyRequests();
    }

    public function test_admin_panel_is_closed_in_production_without_a_password(): void
    {
        config(['admin.password' => null]);
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_public_pages_and_the_payment_webhook_are_not_behind_the_admin_login(): void
    {
        $this->get(route('evertalemc.home'))->assertOk();
        $this->post(route('midtrans.notification'), [])->assertStatus(403);
    }
}
