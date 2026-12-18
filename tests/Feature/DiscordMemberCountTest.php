<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\DiscordInvite;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Jumlah member Discord di hero beranda, dari API invite publik Discord.
 */
class DiscordMemberCountTest extends TestCase
{
    use RefreshDatabase;

    private const INVITE_API = 'https://discord.com/api/v10/invites/ab5dd7pcd?with_counts=true';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->seed(ServerSeeder::class);
        Setting::put(Setting::SOCIAL_DISCORD_URL, 'https://discord.gg/ab5dd7pcd');
        Setting::put(Setting::SOCIAL_DISCORD_LABEL, 'discord.gg/ab5dd7pcd');
    }

    public function test_home_shows_the_member_and_online_count_and_asks_discord_only_once(): void
    {
        Http::fake([self::INVITE_API => Http::response(['code' => 'ab5dd7pcd', 'approximate_member_count' => 2481, 'approximate_presence_count' => 312])]);

        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSee('2.481')
            ->assertSee('Member Discord')
            ->assertSee('312 online · discord.gg/ab5dd7pcd');
        $this->get(route('evertalemc.home'))->assertOk()->assertSee('2.481');

        Http::assertSentCount(1);
    }

    public function test_landing_footer_shows_the_member_and_online_count(): void
    {
        Http::fake([self::INVITE_API => Http::response(['approximate_member_count' => 2481, 'approximate_presence_count' => 312])]);

        $this->get(route('landing'))
            ->assertOk()
            ->assertSeeInOrder(['2.481', 'member', '312', 'online di Discord'], false);
    }

    public function test_store_header_shows_the_member_count(): void
    {
        Http::fake([self::INVITE_API => Http::response(['approximate_member_count' => 2481, 'approximate_presence_count' => 312])]);

        $this->get(route('evertalemc.store'))
            ->assertOk()
            ->assertSee('member di discord.gg/ab5dd7pcd');
    }

    public function test_last_known_count_is_kept_when_discord_fails(): void
    {
        Http::fake([self::INVITE_API => Http::sequence()
            ->push(['approximate_member_count' => 2481, 'approximate_presence_count' => 312])
            ->push(['message' => 'You are being rate limited.'], 429)]);

        $this->get(route('evertalemc.home'))->assertSee('2.481');
        $this->travel(DiscordInvite::CACHE_SECONDS + 1)->seconds();

        $this->get(route('evertalemc.home'))->assertOk()->assertSee('2.481');
        Http::assertSentCount(2);
    }

    public function test_hero_invites_to_discord_without_a_number_when_the_count_is_unknown(): void
    {
        Http::fake([self::INVITE_API => Http::response(['message' => 'Unknown Invite', 'code' => 10006], 404)]);

        $this->get(route('evertalemc.home'))
            ->assertOk()
            ->assertSee('Gabung Discord')
            ->assertDontSee('Member Discord');
    }

    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function inviteUrlProvider(): array
    {
        return [
            'discord.gg' => ['https://discord.gg/ab5dd7pcd', 'ab5dd7pcd'],
            'discord.com/invite' => ['https://discord.com/invite/evertale/', 'evertale'],
            'tanpa https' => ['discord.gg/evertale', 'evertale'],
            'pemendek dsc.gg' => ['https://dsc.gg/evertale', null],
            'kosong' => [null, null],
        ];
    }

    #[DataProvider('inviteUrlProvider')]
    public function test_invite_code_is_read_from_the_discord_link(?string $url, ?string $expectedCode): void
    {
        $this->assertSame($expectedCode, DiscordInvite::inviteCode($url));
    }
}
