<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ServerSeeder::class);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.products.index'))->assertRedirect(route('admin.login'));
    }

    public function test_login_page_renders(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('Masuk ke panel admin')
            ->assertSee('name="password"', false);
    }

    public function test_admin_can_log_in_and_returns_to_the_page_they_wanted(): void
    {
        $admin = User::factory()->create(['email' => 'owner@evertale.test', 'password' => 'rahasia-panjang']);

        $this->get(route('admin.products.index'));

        $this->post(route('admin.login.store'), ['email' => 'owner@evertale.test', 'password' => 'rahasia-panjang'])
            ->assertRedirect(route('admin.products.index'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_wrong_password_shows_an_error_and_stays_logged_out(): void
    {
        User::factory()->create(['email' => 'owner@evertale.test', 'password' => 'rahasia-panjang']);

        $this->from(route('admin.login'))
            ->post(route('admin.login.store'), ['email' => 'owner@evertale.test', 'password' => 'salah'])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

        $this->assertGuest();
    }

    public function test_login_is_locked_after_too_many_failed_attempts(): void
    {
        User::factory()->create(['email' => 'owner@evertale.test', 'password' => 'rahasia-panjang']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('admin.login.store'), ['email' => 'owner@evertale.test', 'password' => 'salah']);
        }

        $this->post(route('admin.login.store'), ['email' => 'owner@evertale.test', 'password' => 'rahasia-panjang'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_logged_in_admin_skips_the_login_page_and_sees_their_name(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Kode Anas']));

        $this->get(route('admin.login'))->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Kode Anas');
    }

    public function test_admin_can_log_out(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $this->assertGuest();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_command_creates_an_admin_that_can_log_in(): void
    {
        $this->artisan('admin:buat', ['email' => 'Owner@Evertale.test'])
            ->expectsQuestion('Nama tampilan', 'Owner')
            ->expectsQuestion('Password (minimal 10 karakter)', 'rahasia-panjang')
            ->expectsQuestion('Ulangi password', 'rahasia-panjang')
            ->assertSuccessful();

        $this->post(route('admin.login.store'), ['email' => 'owner@evertale.test', 'password' => 'rahasia-panjang'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_command_rejects_a_short_password(): void
    {
        $this->artisan('admin:buat', ['email' => 'owner@evertale.test'])
            ->expectsQuestion('Nama tampilan', 'Owner')
            ->expectsQuestion('Password (minimal 10 karakter)', 'pendek')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
