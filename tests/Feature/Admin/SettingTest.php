<?php

namespace Tests\Feature\Admin;

use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        Server::factory()->create(['slug' => 'evertalemc']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function whatsappNumberProvider(): array
    {
        return [
            'awalan 0' => ['0812-3456-7890', '6281234567890'],
            'awalan +62' => ['+62 812 3456 7890', '6281234567890'],
            'awalan 8' => ['81234567890', '6281234567890'],
        ];
    }

    #[DataProvider('whatsappNumberProvider')]
    public function test_whatsapp_number_is_normalized(string $input, string $expected): void
    {
        $this->put(route('admin.settings.update'), ['tab' => 'lainnya', 'whatsapp_admin_number' => $input])
            ->assertRedirect(route('admin.settings', ['tab' => 'lainnya']));

        $this->assertSame($expected, Setting::get(Setting::WHATSAPP_ADMIN_NUMBER));
    }

    public function test_invalid_whatsapp_number_is_rejected(): void
    {
        $this->put(route('admin.settings.update'), ['whatsapp_admin_number' => '12345'])
            ->assertSessionHasErrors('whatsapp_admin_number');
    }

    public function test_whatsapp_number_can_be_cleared(): void
    {
        Setting::put(Setting::WHATSAPP_ADMIN_NUMBER, '6281234567890');

        $this->put(route('admin.settings.update'), ['whatsapp_admin_number' => ''])->assertSessionHasNoErrors();

        $this->assertNull(Setting::get(Setting::WHATSAPP_ADMIN_NUMBER));
    }
}
