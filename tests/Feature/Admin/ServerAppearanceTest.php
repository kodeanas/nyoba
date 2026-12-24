<?php

namespace Tests\Feature\Admin;

use App\Models\Server;
use App\Models\User;
use App\ServerTheme;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ServerAppearanceTest extends TestCase
{
    use RefreshDatabase;

    private Server $jackals;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(ServerSeeder::class);
        $this->jackals = Server::query()->where('slug', 'jackalsid')->sole();
        $this->jackals->update(['is_coming_soon' => false]);
        $this->actingAs(User::factory()->create());
    }

    public function test_appearance_is_saved_and_used_on_the_server_website(): void
    {
        $this->updateJackals([
            'theme_color' => '#E65454',
            'icon' => UploadedFile::fake()->image('ikon.png', 512, 256),
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 2400, 1350),
            'hero_video' => UploadedFile::fake()->create('hero.mp4', 2048, 'video/mp4'),
            'hero_overlay' => 30,
        ])->assertSessionHasNoErrors();

        $this->jackals->refresh();
        $this->assertSame('#e65454', $this->jackals->theme_color);
        $this->assertSame(30, $this->jackals->hero_overlay);
        Storage::disk('public')->assertExists([$this->jackals->icon_path, $this->jackals->hero_image_path, $this->jackals->hero_video_path]);
        $this->assertSame([1920, 1080], array_slice(getimagesizefromstring(Storage::disk('public')->get($this->jackals->hero_image_path)), 0, 2));

        $this->get('/jackalsid')
            ->assertOk()
            ->assertSee('--color-gold-400: #e65454;', false)
            ->assertSee('--theme-rgb: 230 84 84;', false)
            ->assertSee($this->jackals->iconUrl(), false)
            ->assertSee($this->jackals->heroImageUrl(), false)
            ->assertSee($this->jackals->heroVideoUrl(), false)
            ->assertSee('opacity: 0.3', false)
            ->assertDontSee('videos/hero.mp4', false);

        $this->get('/evertalemc')
            ->assertOk()
            ->assertDontSee('--color-gold-400:', false)
            ->assertSee('videos/hero.mp4', false);
    }

    public function test_reset_options_return_to_the_default_look(): void
    {
        $this->updateJackals([
            'theme_color' => '#4cbcf5',
            'icon' => UploadedFile::fake()->image('ikon.png', 256, 128),
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 1920, 1080),
        ]);
        $oldPaths = [$this->jackals->refresh()->icon_path, $this->jackals->hero_image_path];

        $this->updateJackals(['theme_color' => '#4cbcf5', 'theme_color_reset' => '1', 'icon_reset' => '1', 'hero_image_reset' => '1'])
            ->assertSessionHasNoErrors();

        $this->jackals->refresh();
        $this->assertNull($this->jackals->theme_color);
        $this->assertNull($this->jackals->icon_path);
        $this->assertFalse($this->jackals->hasCustomHero());
        Storage::disk('public')->assertMissing($oldPaths);
        $this->get('/jackalsid')->assertDontSee('--color-gold-400:', false)->assertSee('videos/hero.mp4', false);
    }

    public function test_invalid_color_video_and_overlay_are_rejected(): void
    {
        $this->updateJackals([
            'theme_color' => 'merah',
            'hero_video' => UploadedFile::fake()->create('hero.mov', 1024, 'video/quicktime'),
            'hero_overlay' => 95,
        ])->assertSessionHasErrors(['theme_color', 'hero_video', 'hero_overlay']);
    }

    public function test_theme_keeps_buttons_readable_and_ignores_the_default_color(): void
    {
        $this->assertNull(ServerTheme::fromHex(ServerTheme::DEFAULT_COLOR));
        $this->assertNull(ServerTheme::fromHex(null));

        $darkTheme = ServerTheme::fromHex('#200000')->cssVariables();
        $this->assertSame('#ff1a1a', $darkTheme['--color-gold-400']);
        $this->assertSame('#ff9898', $darkTheme['--color-gold-200']);
    }

    public function test_settings_page_shows_the_appearance_fields(): void
    {
        $this->get(route('admin.settings', ['tab' => 'server']))
            ->assertOk()
            ->assertSee('Tampilan website JackalsID')
            ->assertSee('Kegelapan overlay hero');
    }

    /**
     * @param  array<string, mixed>  $appearance
     */
    private function updateJackals(array $appearance): TestResponse
    {
        return $this->put(route('admin.settings.servers.update', $this->jackals), [
            'server_slug' => 'jackalsid',
            'name' => 'JackalsID',
            'address' => 'play.jackals.id',
            ...$appearance,
        ]);
    }
}
