<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Models\VoteSite;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VotePageTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->seed(ServerSeeder::class);
        $this->evertale = Server::query()->where('slug', 'evertalemc')->sole();
    }

    public function test_vote_page_lists_active_sites_of_the_server_in_order(): void
    {
        VoteSite::factory()->for($this->evertale)->create(['name' => 'Situs Kedua', 'sort_order' => 2]);
        VoteSite::factory()->for($this->evertale)->create(['name' => 'Situs Pertama', 'sort_order' => 1, 'description' => 'Wajib vote di sini!']);
        VoteSite::factory()->for($this->evertale)->inactive()->create(['name' => 'Situs Tersembunyi']);
        VoteSite::factory()->for(Server::query()->where('slug', 'jackalsid')->sole())->create(['name' => 'Situs Jackals']);

        $this->get(route('evertalemc.vote'))
            ->assertOk()
            ->assertSee('Target Vote Party')
            ->assertSeeInOrder(['Situs Pertama', 'Wajib vote di sini!', 'Situs Kedua'])
            ->assertDontSee('Situs Tersembunyi')
            ->assertDontSee('Situs Jackals')
            ->assertDontSee('Top Voter')
            ->assertSee('Cara vote')
            ->assertSee('.chesiremate')
            ->assertSee('harus sedang online di server');
    }

    public function test_empty_state_when_no_sites_yet(): void
    {
        $this->get(route('evertalemc.vote'))->assertOk()->assertSee('Situs vote segera hadir');
    }

    public function test_vote_button_opens_the_site_link_in_a_new_tab(): void
    {
        VoteSite::factory()->for($this->evertale)->create(['vote_url' => 'https://minecraft-mp.com/server/365093/vote/']);

        $this->get(route('evertalemc.vote'))
            ->assertSee('<a href="https://minecraft-mp.com/server/365093/vote/" target="_blank" rel="noopener"', false)
            ->assertDontSee('Nickname Minecraft kamu');
    }

    public function test_home_shows_the_first_vote_sites_and_a_link_to_the_vote_page(): void
    {
        VoteSite::factory()->for($this->evertale)->create(['name' => 'Minecraft-MP', 'sort_order' => 1]);
        VoteSite::factory()->for($this->evertale)->create(['name' => 'MC Server List', 'sort_order' => 2]);
        VoteSite::factory()->for($this->evertale)->create(['name' => 'TopG', 'sort_order' => 3]);

        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSee('Vote di Minecraft-MP')
            ->assertSee('Vote di MC Server List')
            ->assertDontSee('Vote di TopG')
            ->assertSee(route('evertalemc.vote'));
    }

    public function test_admin_can_add_a_vote_site_with_a_logo(): void
    {
        Storage::fake('public');

        $this->post(route('admin.vote-sites.store'), [
            'name' => 'Minecraft-MP',
            'vote_url' => 'https://minecraft-mp.com/server/365093/vote/',
            'description' => 'Situs vote terbesar',
            'cooldown_hours' => 24,
            'sort_order' => 1,
            'is_active' => '1',
            'logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ])->assertRedirect(route('admin.vote-sites.index'));

        $voteSite = VoteSite::query()->sole();
        $this->assertTrue($voteSite->server->is($this->evertale));
        Storage::disk('public')->assertExists($voteSite->logo_path);

        $this->get(route('admin.vote-sites.index'))->assertOk()->assertSee('Minecraft-MP')->assertSee('minecraft-mp.com/server/365093/vote/');
    }

    public function test_vote_url_must_be_a_full_link(): void
    {
        $this->post(route('admin.vote-sites.store'), ['name' => 'Asal', 'vote_url' => 'minecraft-mp.com/vote', 'cooldown_hours' => 24, 'sort_order' => 1])
            ->assertSessionHasErrors('vote_url');
    }

    public function test_admin_cannot_edit_another_servers_vote_site(): void
    {
        $other = VoteSite::factory()->for(Server::query()->where('slug', 'jackalsid')->sole())->create();

        $this->get(route('admin.vote-sites.edit', $other))->assertNotFound();
    }

    public function test_cooldown_label(): void
    {
        $this->assertSame(['tiap hari', 'tiap 12 jam', 'tiap 2 hari'], [
            VoteSite::factory()->make(['cooldown_hours' => 24])->cooldownLabel(),
            VoteSite::factory()->make(['cooldown_hours' => 12])->cooldownLabel(),
            VoteSite::factory()->make(['cooldown_hours' => 48])->cooldownLabel(),
        ]);
    }
}
