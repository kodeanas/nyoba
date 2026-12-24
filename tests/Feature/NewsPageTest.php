<?php

namespace Tests\Feature;

use App\Models\NewsPost;
use App\Models\Server;
use App\NewsTag;
use Database\Seeders\NewsPostSeeder;
use Database\Seeders\ServerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Server::factory()->create(['slug' => Server::PRIMARY_SLUG, 'name' => 'EvertaleMC']);
    }

    public function test_news_list_shows_published_posts_pinned_first(): void
    {
        NewsPost::factory()->create(['title' => 'Berita Lama', 'published_at' => now()->subDays(3)]);
        NewsPost::factory()->pinned()->create(['title' => 'Berita Disematkan', 'published_at' => now()->subWeek()]);
        NewsPost::factory()->create(['title' => 'Berita Baru', 'published_at' => now()->subHour()]);
        NewsPost::factory()->draft()->create(['title' => 'Berita Draft']);
        NewsPost::factory()->scheduled()->create(['title' => 'Berita Terjadwal']);

        $this->get(route('server.news.index'))
            ->assertOk()
            ->assertSeeInOrder(['Berita Disematkan', 'Berita Baru', 'Berita Lama'])
            ->assertDontSee('Berita Draft')
            ->assertDontSee('Berita Terjadwal');
    }

    public function test_news_list_can_be_filtered_by_tag(): void
    {
        NewsPost::factory()->create(['title' => 'Event Kastil', 'tag' => NewsTag::Event]);
        NewsPost::factory()->create(['title' => 'Update Server', 'tag' => NewsTag::Update]);

        $this->get(route('server.news.index', ['tag' => 'event']))->assertSee('Event Kastil')->assertDontSee('Update Server');
    }

    public function test_detail_page_renders_markdown_safely(): void
    {
        $post = NewsPost::factory()->create([
            'slug' => 'aman',
            'body' => "## Subjudul\n\n**Tebal** dan [link](https://discord.gg/evertale)\n\n<script>alert('x')</script>\n\n[jahat](javascript:alert(1))",
        ]);

        $this->get(route('server.news.show', $post))
            ->assertOk()
            ->assertSee('<h2>Subjudul</h2>', false)
            ->assertSee('<strong>Tebal</strong>', false)
            ->assertSee('href="https://discord.gg/evertale"', false)
            ->assertDontSee('<script>alert', false)
            ->assertDontSee('javascript:alert', false);
    }

    public function test_draft_and_scheduled_posts_are_not_found(): void
    {
        $this->get(route('server.news.show', NewsPost::factory()->draft()->create()))->assertNotFound();
        $this->get(route('server.news.show', NewsPost::factory()->scheduled()->create()))->assertNotFound();
    }

    public function test_views_are_counted_once_per_visitor_per_day(): void
    {
        $post = NewsPost::factory()->create();

        $this->get(route('server.news.show', $post));
        $this->get(route('server.news.show', $post));
        $this->assertSame(1, $post->refresh()->views_count);

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->get(route('server.news.show', $post));
        $this->assertSame(2, $post->refresh()->views_count);

        $this->travel(1)->days();
        $this->get(route('server.news.show', $post));
        $this->assertSame(3, $post->refresh()->views_count);
    }

    public function test_home_page_shows_the_latest_news_from_the_database(): void
    {
        $this->seed([ServerSeeder::class, NewsPostSeeder::class]);
        NewsPost::factory()->draft()->create(['title' => 'Draft Rahasia']);

        $this->get(route('server.home'))
            ->assertOk()
            ->assertSeeInOrder(['Season 3 Resmi Dimulai!', 'Event Build of the Month: Kastil Melayang'])
            ->assertSee(route('server.news.show', 'season-3-resmi-dimulai'))
            ->assertDontSee('Draft Rahasia');
    }
}
