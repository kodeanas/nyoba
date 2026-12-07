<?php

namespace Tests\Feature;

use App\CommentStatus;
use App\Http\Controllers\GalleryCommentController;
use App\Http\Controllers\StoreAccessController;
use App\Http\Requests\StoreNewsCommentRequest;
use App\Models\CommentBlock;
use App\Models\GalleryAlbum;
use App\Models\GalleryComment;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Models\Player;
use App\Models\Server;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class GalleryTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc']);
        $this->player = Player::factory()->create(['name' => 'NalaBlu', 'edition' => 'java']);
    }

    private function galleryPost(array $attributes = []): GalleryPost
    {
        return GalleryPost::factory()->for($this->server)
            ->has(GalleryMedia::factory()->count(2)->sequence(['sort_order' => 0], ['sort_order' => 1]), 'media')
            ->create($attributes);
    }

    private function asPlayer(): static
    {
        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $this->player->name, 'edition' => $this->player->edition]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function commentPayload(string $body, array $overrides = []): array
    {
        return [
            'body' => $body,
            StoreNewsCommentRequest::TIMESTAMP_FIELD => Crypt::encryptString((string) now()->subMinute()->timestamp),
            ...$overrides,
        ];
    }

    private function sendComment(GalleryPost $post, string $body, array $overrides = [], string $ip = '10.0.0.1')
    {
        return $this->asPlayer()
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(route('evertalemc.gallery.comments.store', $post), $this->commentPayload($body, $overrides));
    }

    public function test_grid_lists_only_published_posts_of_the_server_newest_first_with_pinned_on_top(): void
    {
        $older = $this->galleryPost(['caption' => 'Postingan lama', 'published_at' => now()->subDays(20)]);
        $newer = $this->galleryPost(['caption' => 'Postingan baru', 'published_at' => now()->subHour()]);
        $pinned = $this->galleryPost(['caption' => 'Postingan pin', 'published_at' => now()->subDays(30), 'is_pinned' => true]);
        $draft = $this->galleryPost(['published_at' => null]);
        $scheduled = $this->galleryPost(['published_at' => now()->addDay()]);
        $otherServer = GalleryPost::factory()->has(GalleryMedia::factory(), 'media')->create();

        $response = $this->get(route('evertalemc.gallery'))->assertOk();

        $response->assertSeeInOrder([
            'data-gallery-open="gallery-post-'.$pinned->id.'"',
            'data-gallery-open="gallery-post-'.$newer->id.'"',
            'data-gallery-open="gallery-post-'.$older->id.'"',
        ], false);
        foreach ([$draft, $scheduled, $otherServer] as $hiddenPost) {
            $response->assertDontSee('data-gallery-open="gallery-post-'.$hiddenPost->id.'"', false);
        }
        $response->assertSee('3</span> postingan', false);
    }

    public function test_album_filter_limits_the_grid(): void
    {
        $album = GalleryAlbum::factory()->for($this->server)->create(['name' => 'Build Pemain', 'slug' => 'build-pemain']);
        $inAlbum = $this->galleryPost(['gallery_album_id' => $album->id]);
        $outside = $this->galleryPost();

        $this->get(route('evertalemc.gallery', ['album' => 'build-pemain']))
            ->assertOk()
            ->assertSee('Build Pemain')
            ->assertSee('data-gallery-open="gallery-post-'.$inAlbum->id.'"', false)
            ->assertDontSee('data-gallery-open="gallery-post-'.$outside->id.'"', false);
    }

    public function test_partial_returns_only_the_post_dialog_with_media_and_threaded_comments(): void
    {
        $post = $this->galleryPost(['caption' => 'Kastil Lunaris karya NalaBlu', 'builder_name' => 'NalaBlu']);
        GalleryMedia::factory()->youtube('MmB9b5njVbA')->for($post, 'post')->create(['sort_order' => 5]);
        $comment = GalleryComment::factory()->for($post, 'post')->create(['body' => 'Detail interiornya gila']);
        GalleryComment::factory()->for($post, 'post')->create(['parent_id' => $comment->id, 'body' => 'Setuju banget']);
        GalleryComment::factory()->for($post, 'post')->hidden()->create(['body' => 'Komentar tersembunyi']);

        $this->get(route('evertalemc.gallery.show', [$post, 'partial' => 1]))
            ->assertOk()
            ->assertDontSee('<html', false)
            ->assertSee('id="gallery-post-'.$post->id.'"', false)
            ->assertSee('Kastil Lunaris karya NalaBlu')
            ->assertSee('Build oleh')
            ->assertSee('data-gallery-play="MmB9b5njVbA"', false)
            ->assertSeeInOrder(['Detail interiornya gila', 'Setuju banget'])
            ->assertDontSee('Komentar tersembunyi')
            ->assertSee('Masukkan nickname untuk like');
    }

    public function test_direct_link_renders_the_grid_with_the_post_opened(): void
    {
        $post = $this->galleryPost();

        $this->get(route('evertalemc.gallery.show', $post))
            ->assertOk()
            ->assertSee('Gallery EvertaleMC')
            ->assertSee('data-gallery-autoopen', false);
    }

    public function test_unpublished_or_foreign_posts_are_not_found(): void
    {
        $this->get(route('evertalemc.gallery.show', $this->galleryPost(['published_at' => null])))->assertNotFound();
        $this->get(route('evertalemc.gallery.show', GalleryPost::factory()->create()))->assertNotFound();
    }

    public function test_like_toggles_per_player_and_guests_are_sent_to_the_nickname_gate(): void
    {
        $post = $this->galleryPost();

        $this->postJson(route('evertalemc.gallery.like', $post))
            ->assertUnauthorized()
            ->assertJson(['redirect' => route('evertalemc.store')]);

        $this->asPlayer()->postJson(route('evertalemc.gallery.like', $post))->assertOk()->assertJson(['liked' => true, 'count' => 1]);
        $this->asPlayer()->postJson(route('evertalemc.gallery.like', $post))->assertOk()->assertJson(['liked' => false, 'count' => 0]);
    }

    public function test_player_can_comment_and_gets_the_rendered_comment_back(): void
    {
        $post = $this->galleryPost();

        $this->sendComment($post, 'Keren banget buildnya!')
            ->assertOk()
            ->assertJson(['held' => false, 'parent_id' => null, 'message' => 'Komentarmu sudah terkirim.'])
            ->assertJsonPath('html', fn (string $html): bool => str_contains($html, 'Keren banget buildnya!') && str_contains($html, 'NalaBlu'));

        $comment = GalleryComment::query()->sole();
        $this->assertSame([CommentStatus::Visible, $this->player->id, 'NalaBlu'], [$comment->status, $comment->player_id, $comment->author_name]);
    }

    public function test_reply_to_a_reply_is_attached_to_the_main_comment(): void
    {
        $post = $this->galleryPost();
        $main = GalleryComment::factory()->for($post, 'post')->create();
        $reply = GalleryComment::factory()->for($post, 'post')->create(['parent_id' => $main->id]);

        $this->sendComment($post, '@Steve setuju!', ['parent_id' => $reply->id])
            ->assertOk()
            ->assertJson(['parent_id' => $main->id]);

        $this->assertSame($main->id, GalleryComment::query()->latest('id')->first()->parent_id);
    }

    public function test_one_ip_can_only_send_three_comments_per_three_minutes(): void
    {
        $post = $this->galleryPost();

        foreach (['Komentar satu', 'Komentar dua', 'Komentar tiga'] as $body) {
            $this->sendComment($post, $body)->assertOk();
        }

        $this->sendComment($post, 'Komentar empat')
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Coba lagi dalam'));

        $this->sendComment($post, 'Dari IP lain', ip: '10.0.0.2')->assertOk();

        [, $seconds] = GalleryCommentController::RATE_LIMIT;
        $this->travel($seconds + 1)->seconds();

        $this->sendComment($post, 'Komentar empat')->assertOk();
        $this->assertSame(5, GalleryComment::query()->count());
    }

    public function test_comments_are_rejected_after_the_closing_date(): void
    {
        $post = $this->galleryPost(['comments_close_at' => now()->addHour()]);

        $this->sendComment($post, 'Masih dibuka')->assertOk();

        $this->travel(2)->hours();

        $this->sendComment($post, 'Sudah ditutup?')
            ->assertUnprocessable()
            ->assertJson(['message' => 'Komentar untuk postingan ini sudah ditutup.']);

        $this->asPlayer()->get(route('evertalemc.gallery.show', [$post, 'partial' => 1]))
            ->assertSee('Komentar untuk postingan ini sudah ditutup.')
            ->assertDontSee('data-gallery-comment-form', false);
    }

    public function test_links_are_held_for_review_and_blocked_or_staff_nicknames_are_rejected(): void
    {
        $post = $this->galleryPost();

        $this->sendComment($post, 'Mampir ke www.server-lain.com ya')
            ->assertOk()
            ->assertJson(['held' => true, 'html' => null]);
        $this->assertSame(CommentStatus::Pending, GalleryComment::query()->sole()->status);

        CommentBlock::query()->create(['type' => 'nickname', 'value' => 'nalablu', 'label' => 'NalaBlu']);
        $this->sendComment($post, 'Halo semua', ip: '10.0.0.9')->assertUnprocessable();

        CommentBlock::query()->delete();
        Setting::put(Setting::STAFF_NICKNAMES, "NalaBlu\nEverAdmin");
        $this->sendComment($post, 'Halo semua', ip: '10.0.0.9')
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'milik staff'));
    }

    public function test_bot_traps_and_guests_are_rejected(): void
    {
        $post = $this->galleryPost();

        $this->sendComment($post, 'Aku bot', [StoreNewsCommentRequest::HONEYPOT_FIELD => 'http://spam.test'])->assertUnprocessable();
        $this->sendComment($post, 'Terlalu cepat', [StoreNewsCommentRequest::TIMESTAMP_FIELD => Crypt::encryptString((string) now()->timestamp)])->assertUnprocessable();

        $this->flushSession();
        $this->postJson(route('evertalemc.gallery.comments.store', $post), $this->commentPayload('Tamu'))
            ->assertUnauthorized();

        $this->assertDatabaseCount('gallery_comments', 0);
    }
}
