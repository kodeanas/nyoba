<?php

namespace Tests\Feature;

use App\LegalPage;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegalPageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{LegalPage, string}>
     */
    public static function pages(): array
    {
        return [
            'syarat' => [LegalPage::Terms, 'Pembeli di bawah umur'],
            'privasi' => [LegalPage::Privacy, 'Data yang kami kumpulkan'],
            'refund' => [LegalPage::Refund, 'Cara mengajukan'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_page_shows_its_default_text(LegalPage $page, string $heading): void
    {
        $this->get(route('legal.show', $page))
            ->assertOk()
            ->assertSee('<title>'.e($page->title()).' — Evertale Network</title>', false)
            ->assertSee($heading)
            ->assertSee('Terakhir diperbarui 20 Desember 2026');
    }

    public function test_footer_links_to_every_legal_page(): void
    {
        $this->seed(ServerSeeder::class);

        foreach (['landing', 'evertalemc.home'] as $routeName) {
            $response = $this->get(route($routeName))->assertOk();

            foreach (LegalPage::cases() as $page) {
                $response->assertSee('href="'.route('legal.show', $page).'"', false);
            }
        }
    }

    public function test_unknown_slug_is_not_a_legal_page(): void
    {
        $this->get('/kebijakan-lain')->assertNotFound();
    }

    public function test_admin_can_edit_a_page_and_reset_it_to_the_default(): void
    {
        $this->actingAs(User::factory()->create());
        $this->travelTo('2027-01-05 10:00:00');

        $this->put(route('admin.settings.update'), ['tab' => 'legal', LegalPage::Refund->inputName() => "## Aturan baru\n\nRefund 14 hari. <script>alert(1)</script>"])
            ->assertRedirect(route('admin.settings', ['tab' => 'legal']));

        $this->get(route('legal.show', LegalPage::Refund))
            ->assertSee('<h2>Aturan baru</h2>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Terakhir diperbarui 5 Januari 2027');
        $this->get(route('legal.show', LegalPage::Terms))->assertSee('Terakhir diperbarui 20 Desember 2026');

        $this->put(route('admin.settings.update'), ['tab' => 'legal', LegalPage::Refund->inputName() => '']);

        $this->assertNull(Setting::get(LegalPage::Refund->settingKey()));
        $this->get(route('legal.show', LegalPage::Refund))->assertSee('Cara mengajukan');
    }

    public function test_saving_unchanged_text_keeps_the_date(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.settings.update'), ['tab' => 'legal', LegalPage::Privacy->inputName() => LegalPage::Privacy->defaultBody()]);

        $this->assertFalse(LegalPage::Privacy->isCustomized());
        $this->assertSame('2026-12-20', LegalPage::Privacy->updatedAt()->toDateString());
    }

    public function test_legal_pages_stay_open_during_maintenance(): void
    {
        Setting::put(Setting::MAINTENANCE_ENABLED, '1');

        $this->get(route('legal.show', LegalPage::Terms))->assertOk()->assertSee('Syarat');
        $this->get(route('landing'))->assertServiceUnavailable();
    }

    public function test_admin_tab_shows_the_editors(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings', ['tab' => 'legal']))
            ->assertOk()
            ->assertSee('name="'.LegalPage::Terms->inputName().'"', false)
            ->assertSee('Teks bawaan');
    }
}
