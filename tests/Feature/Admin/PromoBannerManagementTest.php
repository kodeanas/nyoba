<?php

namespace Tests\Feature\Admin;

use App\BannerTone;
use App\Models\PromoBanner;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PromoBannerManagementTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        Storage::fake('public');
        $this->evertale = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'badge_text' => 'Promo terbatas',
            'badge_icon' => 'zap',
            'badge_tone' => 'red',
            'title' => 'Season 3 Sale',
            'highlight' => 'Diskon 25% Semua Rank',
            'description' => 'Semua rank lagi diskon.',
            'cta_label' => 'Belanja sekarang',
            'cta_url' => '/evertalemc/store/rank',
            'tone' => 'gold',
            'sort_order' => 1,
            'is_active' => '1',
            ...$overrides,
        ];
    }

    public function test_admin_can_create_a_banner_with_an_image(): void
    {
        $this->post(route('admin.promo-banners.store'), $this->payload([
            'image' => UploadedFile::fake()->image('banner.png', 1000, 500),
        ]))->assertRedirect(route('admin.promo-banners.index'));

        $banner = PromoBanner::query()->sole();
        $this->assertSame($this->evertale->id, $banner->server_id);
        $this->assertSame(BannerTone::Gold, $banner->tone);
        $this->assertSame(BannerTone::Red, $banner->badge_tone);
        $this->assertSame('/evertalemc/store/rank', $banner->cta_url);
        $this->assertStringStartsWith(PromoBanner::IMAGE_DIRECTORY.'/', $banner->image_path);
        Storage::disk('public')->assertExists($banner->image_path);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validCtaUrlProvider(): array
    {
        return [
            'halaman website' => ['/evertalemc/store'],
            'anchor' => ['#rank'],
            'situs lain' => ['https://discord.gg/evertale'],
        ];
    }

    #[DataProvider('validCtaUrlProvider')]
    public function test_cta_url_accepts_internal_paths_anchors_and_full_urls(string $url): void
    {
        $this->post(route('admin.promo-banners.store'), $this->payload(['cta_url' => $url]))->assertSessionHasNoErrors();

        $this->assertSame($url, PromoBanner::query()->sole()->cta_url);
    }

    public function test_invalid_cta_url_is_rejected(): void
    {
        $this->post(route('admin.promo-banners.store'), $this->payload(['cta_url' => 'javascript:alert(1)']))
            ->assertSessionHasErrors('cta_url');

        $this->assertDatabaseCount('promo_banners', 0);
    }

    public function test_cta_label_and_url_must_be_filled_together(): void
    {
        $this->post(route('admin.promo-banners.store'), $this->payload(['cta_url' => '']))
            ->assertSessionHasErrors('cta_url');

        $this->post(route('admin.promo-banners.store'), $this->payload(['cta_label' => '', 'cta_url' => '']))
            ->assertSessionHasNoErrors();
    }

    public function test_schedule_end_must_be_after_start(): void
    {
        $this->post(route('admin.promo-banners.store'), $this->payload([
            'starts_at' => '2026-12-10T10:00',
            'ends_at' => '2026-12-09T10:00',
        ]))->assertSessionHasErrors('ends_at');
    }

    public function test_uploading_a_new_image_replaces_the_old_file(): void
    {
        $oldPath = UploadedFile::fake()->image('old.png')->store(PromoBanner::IMAGE_DIRECTORY, 'public');
        $banner = PromoBanner::factory()->for($this->evertale)->create(['image_path' => $oldPath]);

        $this->put(route('admin.promo-banners.update', $banner), $this->payload([
            'image' => UploadedFile::fake()->image('new.png', 1000, 500),
        ]))->assertRedirect(route('admin.promo-banners.index'));

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($banner->refresh()->image_path);
    }

    public function test_image_can_be_removed_and_bundled_images_are_never_deleted(): void
    {
        $banner = PromoBanner::factory()->for($this->evertale)->create(['image_path' => 'images/banner-evertalemc.png']);

        $this->put(route('admin.promo-banners.update', $banner), $this->payload(['remove_image' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertNull($banner->refresh()->image_path);
        $this->assertFileExists(public_path('images/banner-evertalemc.png'));
    }

    public function test_deleting_a_banner_deletes_its_uploaded_image(): void
    {
        $path = UploadedFile::fake()->image('banner.png')->store(PromoBanner::IMAGE_DIRECTORY, 'public');
        $banner = PromoBanner::factory()->for($this->evertale)->create(['image_path' => $path]);

        $this->delete(route('admin.promo-banners.destroy', $banner))->assertRedirect(route('admin.promo-banners.index'));

        $this->assertModelMissing($banner);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_banner_of_another_server_is_not_found(): void
    {
        $otherServer = Server::factory()->comingSoon()->create(['slug' => 'jackalsid', 'sort_order' => 2]);
        $banner = PromoBanner::factory()->for($otherServer)->create();

        $this->get(route('admin.promo-banners.edit', $banner))->assertNotFound();
        $this->delete(route('admin.promo-banners.destroy', $banner))->assertNotFound();
        $this->assertModelExists($banner);
    }

    public function test_form_shows_the_live_preview_and_recommended_ratio(): void
    {
        $banner = PromoBanner::factory()->for($this->evertale)->create(['title' => 'Season 3 Sale']);

        $this->get(route('admin.promo-banners.edit', $banner))
            ->assertOk()
            ->assertSee('data-banner-preview', false)
            ->assertSee('Season 3 Sale')
            ->assertSee(PromoBanner::IMAGE_RATIO)
            ->assertSee(PromoBanner::IMAGE_RECOMMENDED_SIZE);
    }

    public function test_index_lists_banners_with_their_schedule_status(): void
    {
        PromoBanner::factory()->for($this->evertale)->create(['title' => 'Banner tayang']);
        PromoBanner::factory()->for($this->evertale)->scheduled()->create(['title' => 'Banner nanti']);
        PromoBanner::factory()->for($this->evertale)->ended()->create(['title' => 'Banner lama']);

        $this->get(route('admin.promo-banners.index'))
            ->assertOk()
            ->assertSeeInOrder(['Tayang', 'Banner tayang', 'Terjadwal', 'Banner nanti', 'Berakhir', 'Banner lama']);
    }
}
