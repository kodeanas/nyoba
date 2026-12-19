<?php

namespace Tests\Feature\Admin;

use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\Services\WebpImageStore;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrandingSettingTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        Storage::fake('public');
        $this->seed(ServerSeeder::class);
        $this->evertale = Server::query()->where('slug', 'evertalemc')->sole();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function tabProvider(): array
    {
        return [
            'tampilan' => ['tampilan', 'Logo utama'],
            'server' => ['server', 'Tagline (judul besar di beranda server)'],
            'sosial' => ['sosial', 'Link Discord'],
            'lainnya' => ['lainnya', 'Nomor WhatsApp'],
        ];
    }

    #[DataProvider('tabProvider')]
    public function test_each_tab_renders(string $tab, string $expectedText): void
    {
        $this->get(route('admin.settings', ['tab' => $tab]))->assertOk()->assertSee($expectedText);
    }

    public function test_saving_one_tab_does_not_clear_another(): void
    {
        Setting::put(Setting::WHATSAPP_ADMIN_NUMBER, '6281234567890');

        $this->put(route('admin.settings.update'), ['tab' => 'sosial', 'social_discord_url' => 'https://discord.gg/evertale'])
            ->assertRedirect(route('admin.settings', ['tab' => 'sosial']));

        $this->assertSame('6281234567890', Setting::get(Setting::WHATSAPP_ADMIN_NUMBER));
        $this->assertSame('https://discord.gg/evertale', Setting::get(Setting::SOCIAL_DISCORD_URL));
    }

    public function test_network_logo_can_be_uploaded_and_reset_to_the_default(): void
    {
        $this->put(route('admin.settings.update'), ['tab' => 'tampilan', 'network_icon' => UploadedFile::fake()->image('ikon.png', 512, 512)]);

        $path = Setting::get(Setting::NETWORK_ICON);
        $this->assertStringStartsWith(Setting::IMAGE_DIRECTORY.'/', $path);
        Storage::disk('public')->assertExists($path);
        $this->get(route('landing'))->assertSee(asset('storage/'.$path), false);

        $this->put(route('admin.settings.update'), ['tab' => 'tampilan', 'reset_network_icon' => '1']);

        Storage::disk('public')->assertMissing($path);
        $this->assertSame('images/logo-et.webp', Setting::get(Setting::NETWORK_ICON));
    }

    public function test_uploaded_logos_are_shrunk_to_webp(): void
    {
        $this->put(route('admin.settings.update'), ['tab' => 'tampilan', 'network_icon' => UploadedFile::fake()->image('ikon.png', 512, 512)]);
        $this->put(route('admin.settings.servers.update', $this->evertale), [
            'name' => 'EvertaleMC',
            'address' => 'evertalemc.id',
            'logo' => UploadedFile::fake()->image('logo.png', 2400, 900),
        ])->assertSessionHasNoErrors();

        $iconPath = Setting::get(Setting::NETWORK_ICON);
        $logoPath = $this->evertale->refresh()->logo_path;

        $this->assertStringEndsWith('.webp', $iconPath);
        $this->assertSame([WebpImageStore::ICON_MAX_HEIGHT, WebpImageStore::ICON_MAX_HEIGHT], array_slice(getimagesizefromstring(Storage::disk('public')->get($iconPath)), 0, 2));
        $this->assertStringEndsWith('.webp', $logoPath);
        $this->assertSame([960, WebpImageStore::LOGO_MAX_HEIGHT], array_slice(getimagesizefromstring(Storage::disk('public')->get($logoPath)), 0, 2));
    }

    public function test_migration_moves_existing_logos_to_webp(): void
    {
        Storage::disk('public')->put('servers/lama.png', UploadedFile::fake()->image('lama.png', 1200, 480)->getContent());
        $this->evertale->update(['logo_path' => 'servers/lama.png']);
        Server::query()->where('slug', 'jackalsid')->update(['logo_path' => 'images/logo-jackalsid.png']);
        Setting::put(Setting::NETWORK_LOGO, 'images/logo-evertale.png');

        (require database_path('migrations/2026_12_19_073454_optimize_logo_images.php'))->up();

        $logoPath = $this->evertale->refresh()->logo_path;
        $this->assertStringStartsWith('servers/', $logoPath);
        $this->assertStringEndsWith('.webp', $logoPath);
        Storage::disk('public')->assertExists($logoPath);
        Storage::disk('public')->assertMissing('servers/lama.png');
        $this->assertSame('images/logo-jackalsid.webp', Server::query()->where('slug', 'jackalsid')->value('logo_path'));
        $this->assertSame('images/logo-evertale.webp', DB::table('settings')->where('key', Setting::NETWORK_LOGO)->value('value'));
    }

    public function test_bundled_logos_have_a_webp_version(): void
    {
        foreach ([Setting::get(Setting::NETWORK_LOGO), Setting::get(Setting::NETWORK_ICON), ...Server::query()->pluck('logo_path')] as $path) {
            $this->assertStringEndsWith('.webp', $path);
            $this->assertFileExists(public_path($path));
        }
    }

    public function test_landing_texts_are_editable_and_subtitle_can_be_emptied(): void
    {
        $this->put(route('admin.settings.update'), ['tab' => 'tampilan', 'landing_title' => 'Pilih dunia petualanganmu', 'landing_subtitle' => ''])
            ->assertSessionHasNoErrors();

        $this->get(route('landing'))
            ->assertSee('Pilih dunia petualanganmu')
            ->assertDontSee(Setting::DEFAULTS[Setting::LANDING_SUBTITLE]);
    }

    public function test_social_links_must_be_full_urls(): void
    {
        $this->put(route('admin.settings.update'), ['tab' => 'sosial', 'social_tiktok_url' => 'tiktok.com/@evertale'])
            ->assertSessionHasErrors('social_tiktok_url');
    }

    public function test_footer_only_shows_filled_social_links(): void
    {
        Setting::put(Setting::SOCIAL_YOUTUBE_URL, 'https://www.youtube.com/@evertale');

        $this->get(route('evertalemc.news.index'))
            ->assertSee('href="https://www.youtube.com/@evertale"', false)
            ->assertDontSee('TikTok');
    }

    public function test_server_profile_is_editable_and_shown_on_the_site(): void
    {
        $this->put(route('admin.settings.servers.update', $this->evertale), [
            'server_slug' => 'evertalemc',
            'name' => 'EvertaleMC',
            'logo' => UploadedFile::fake()->image('logo.png', 1200, 480),
            'address' => 'mc.evertale.id',
            'bedrock_port' => '19133',
            'versions' => '1.21.x',
            'modes' => 'Survival · Skyblock · Oneblock',
            'tagline' => 'Petualangan baru menunggumu!',
            'subtitle' => 'Gabung sekarang, gratis.',
            'description' => 'Server survival paling santai se-Indonesia.',
        ])->assertRedirect(route('admin.settings', ['tab' => 'server']).'#server-evertalemc');

        $this->evertale->refresh();
        Storage::disk('public')->assertExists($this->evertale->logo_path);

        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSee('Petualangan baru menunggumu!')
            ->assertSee('Gabung sekarang, gratis.')
            ->assertSee('mc.evertale.id')
            ->assertSee('19133')
            ->assertSee('Versi 1.21.x')
            ->assertSee('Server survival paling santai se-Indonesia.')
            ->assertSee(asset('storage/'.$this->evertale->logo_path), false);

        $this->get(route('landing'))->assertSee('Survival · Skyblock · Oneblock');
    }

    public function test_server_address_is_validated(): void
    {
        $this->put(route('admin.settings.servers.update', $this->evertale), ['name' => 'EvertaleMC', 'address' => 'bukan alamat!'])
            ->assertSessionHasErrors('address');
    }

    public function test_coming_soon_servers_are_not_clickable_on_the_landing_page(): void
    {
        $this->get(route('landing'))
            ->assertSee('href="'.route('evertalemc.home').'"', false)
            ->assertSee('Masuk ke EvertaleMC')
            ->assertSee('Segera Hadir');
    }

    public function test_hidden_servers_are_left_out_of_the_landing_page(): void
    {
        $jackals = Server::query()->where('slug', 'jackalsid')->sole();
        $this->get(route('landing'))->assertSee('alt="JackalsID"', false);

        $this->put(route('admin.settings.servers.update', $jackals), [
            'name' => 'JackalsID', 'address' => $jackals->address, 'is_coming_soon' => '1', 'is_hidden' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($jackals->refresh()->is_hidden);
        $this->get(route('admin.settings', ['tab' => 'server']))->assertSee('Disembunyikan');
        $this->get(route('landing'))
            ->assertOk()
            ->assertDontSee('alt="JackalsID"', false)
            ->assertSee('alt="EvertaleMC"', false);
    }

    public function test_server_seeder_never_overwrites_admin_changes(): void
    {
        $this->evertale->update(['name' => 'Evertale Baru', 'tagline' => 'Tagline dari admin']);

        $this->seed(ServerSeeder::class);

        $this->evertale->refresh();
        $this->assertSame(['Evertale Baru', 'Tagline dari admin'], [$this->evertale->name, $this->evertale->tagline]);
    }
}
