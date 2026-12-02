<?php

namespace Tests\Feature\Admin;

use App\CommentBlockType;
use App\CommentStatus;
use App\Models\CommentBlock;
use App\Models\NewsComment;
use App\Models\NewsPost;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\NewsTag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NewsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        Storage::fake('public');
        Server::factory()->create(['slug' => 'evertalemc']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'title' => 'Season 3 Resmi Dimulai!',
            'tag' => 'update',
            'body' => "Dunia **baru** sudah dibuka!\n\n- Biome custom",
            'author_name' => 'EverAdmin',
            'status' => 'publish',
            'published_at' => '',
            'comments_enabled' => '1',
            ...$overrides,
        ];
    }

    public function test_admin_can_publish_a_post_with_a_cover(): void
    {
        $this->post(route('admin.news.store'), $this->payload([
            'cover' => UploadedFile::fake()->image('cover.png', 1280, 720),
        ]))->assertRedirect(route('admin.news.index'));

        $post = NewsPost::query()->sole();
        $this->assertSame('season-3-resmi-dimulai', $post->slug);
        $this->assertSame(NewsTag::Update, $post->tag);
        $this->assertSame('Dunia baru sudah dibuka! Biome custom', $post->excerpt);
        $this->assertTrue($post->isPublished());
        Storage::disk('public')->assertExists($post->cover_path);
    }

    public function test_draft_and_scheduled_posts(): void
    {
        $this->post(route('admin.news.store'), $this->payload(['title' => 'Draft', 'status' => 'draft']));
        $this->post(route('admin.news.store'), $this->payload(['title' => 'Nanti', 'published_at' => now()->addDay()->format('Y-m-d\TH:i')]));

        $this->assertNull(NewsPost::query()->where('slug', 'draft')->value('published_at'));
        $this->assertSame('scheduled', NewsPost::query()->where('slug', 'nanti')->sole()->publicationStatus());
    }

    public function test_author_must_be_a_minecraft_nickname(): void
    {
        $this->post(route('admin.news.store'), $this->payload(['author_name' => 'Admin Ganteng!']))->assertSessionHasErrors('author_name');
    }

    public function test_editor_can_upload_images_and_preview_markdown(): void
    {
        $url = $this->postJson(route('admin.news.images.store'), ['image' => UploadedFile::fake()->image('isi.png')])
            ->assertOk()
            ->json('url');
        $this->assertStringContainsString('/storage/news/content/', $url);

        $this->postJson(route('admin.news.preview'), ['body' => '**halo** <script>x</script>'])
            ->assertOk()
            ->assertJson(['html' => "<p><strong>halo</strong> x</p>\n"]);
    }

    public function test_deleting_a_post_removes_its_comments_and_cover(): void
    {
        $cover = UploadedFile::fake()->image('cover.png')->store(NewsPost::IMAGE_DIRECTORY, 'public');
        $post = NewsPost::factory()->create(['cover_path' => $cover]);
        NewsComment::factory()->for($post, 'post')->create();

        $this->delete(route('admin.news.destroy', $post))->assertRedirect(route('admin.news.index'));

        $this->assertModelMissing($post);
        $this->assertDatabaseCount('news_comments', 0);
        Storage::disk('public')->assertMissing($cover);
    }

    public function test_pending_comments_are_listed_and_can_be_approved(): void
    {
        $comment = NewsComment::factory()->pending('Berisi link')->create(['body' => 'cek situs ini']);

        $this->get(route('admin.comments.index'))->assertOk()->assertSee('cek situs ini')->assertSee('Berisi link');

        $this->post(route('admin.comments.approve', $comment))->assertRedirect();
        $this->assertSame(CommentStatus::Visible, $comment->refresh()->status);
    }

    public function test_admin_can_reply_as_staff(): void
    {
        $comment = NewsComment::factory()->create();

        $this->post(route('admin.comments.reply', $comment), ['author_name' => 'EverAdmin', 'body' => 'Siap, kami cek!'])->assertRedirect();

        $reply = $comment->replies()->sole();
        $this->assertTrue($reply->is_staff);
        $this->assertSame(CommentStatus::Visible, $reply->status);
        $this->assertSame($comment->news_post_id, $reply->news_post_id);
    }

    public function test_blocking_by_ip_hides_all_comments_from_that_ip(): void
    {
        $ipHash = NewsComment::hashIp('10.0.0.5');
        $comment = NewsComment::factory()->create(['ip_hash' => $ipHash]);
        $sameIp = NewsComment::factory()->create(['ip_hash' => $ipHash]);
        $otherIp = NewsComment::factory()->create();

        $this->post(route('admin.comments.block', $comment), ['type' => 'ip', 'reason' => 'Spam', 'hide_existing' => '1'])->assertRedirect();

        $this->assertTrue(CommentBlock::query()->where('type', CommentBlockType::Ip)->where('value', $ipHash)->exists());
        $this->assertSame(CommentStatus::Hidden, $sameIp->refresh()->status);
        $this->assertSame(CommentStatus::Visible, $otherIp->refresh()->status);

        $this->get(route('admin.comments.index', ['tab' => 'blocked']))->assertSee('Spam');
    }

    public function test_settings_store_staff_nicknames_and_banned_words_as_lists(): void
    {
        $this->put(route('admin.settings.update'), [
            'whatsapp_admin_number' => '',
            'staff_nicknames' => "EverAdmin, Kael\n\nEverAdmin",
            'banned_words' => "anjay\n  kasar  ",
        ])->assertSessionHasNoErrors();

        $this->assertSame(['EverAdmin', 'Kael'], Setting::list(Setting::STAFF_NICKNAMES));
        $this->assertSame(['anjay', 'kasar'], Setting::list(Setting::BANNED_WORDS));
    }
}
