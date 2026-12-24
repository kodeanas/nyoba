<?php

namespace Tests\Feature;

use App\CommentBlockType;
use App\CommentStatus;
use App\Http\Controllers\StoreAccessController;
use App\Http\Requests\StoreNewsCommentRequest;
use App\Models\CommentBlock;
use App\Models\NewsComment;
use App\Models\NewsPost;
use App\Models\Player;
use App\Models\Server;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class NewsCommentTest extends TestCase
{
    use RefreshDatabase;

    private NewsPost $post;

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        Server::factory()->create(['slug' => Server::PRIMARY_SLUG, 'name' => 'EvertaleMC']);
        $this->post = NewsPost::factory()->create(['title' => 'Season 3 Resmi Dimulai', 'slug' => 'season-3']);
        $this->player = Player::factory()->create(['name' => 'NalaBlu']);
    }

    private function actingAsPlayer(?Player $player = null): static
    {
        $player ??= $this->player;

        return $this->withSession([StoreAccessController::SESSION_KEY => ['name' => $player->name, 'edition' => $player->edition]]);
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function comment(string $body, array $overrides = [], string $ip = '10.0.0.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('server.news.comments.store', $this->post), [
            'body' => $body,
            StoreNewsCommentRequest::TIMESTAMP_FIELD => Crypt::encryptString((string) now()->subSeconds(10)->timestamp),
            ...$overrides,
        ]);
    }

    public function test_player_can_comment_and_it_shows_on_the_page(): void
    {
        $this->actingAsPlayer()->comment('Mantap, gas main!')->assertRedirect();

        $comment = NewsComment::query()->sole();
        $this->assertSame(CommentStatus::Visible, $comment->status);
        $this->assertSame('NalaBlu', $comment->author_name);
        $this->assertSame(NewsComment::hashIp('10.0.0.1'), $comment->ip_hash);
        $this->assertNotSame('10.0.0.1', $comment->ip_hash);

        $this->get(route('server.news.show', $this->post))->assertSee('Mantap, gas main!');
    }

    public function test_guest_is_sent_to_the_nickname_gate_and_back(): void
    {
        $this->comment('Halo')->assertRedirect(route('server.store'));

        $this->assertDatabaseCount('news_comments', 0);
        $this->assertSame(route('server.news.show', $this->post).'#komentar', session('url.intended'));
    }

    public function test_comments_with_links_or_banned_words_are_held_for_review(): void
    {
        Setting::put(Setting::BANNED_WORDS, "anjay\nkasar");

        $this->actingAsPlayer()->comment('Cek https://server-lain.com')->assertSessionHas('comment_status');
        $this->travel(2)->minutes();
        $this->actingAsPlayer()->comment('Dasar KASAR kamu')->assertRedirect();

        $this->assertSame([CommentStatus::Pending, CommentStatus::Pending], NewsComment::query()->pluck('status')->all());
        $this->get(route('server.news.show', $this->post))->assertDontSee('server-lain.com')->assertDontSee('Dasar KASAR');
    }

    public function test_one_comment_per_minute_per_nickname(): void
    {
        $this->actingAsPlayer()->comment('Komentar pertama')->assertSessionHasNoErrors();
        $this->actingAsPlayer()->comment('Komentar kedua', ip: '10.0.0.2')->assertSessionHasErrors('body');

        $this->travel(61)->seconds();
        $this->actingAsPlayer()->comment('Komentar ketiga', ip: '10.0.0.2')->assertSessionHasNoErrors();

        $this->assertSame(2, NewsComment::query()->count());
    }

    public function test_same_ip_cannot_bypass_the_limit_by_changing_nickname(): void
    {
        $otherPlayer = Player::factory()->create(['name' => 'AkunKedua']);

        $this->actingAsPlayer()->comment('Dari akun satu')->assertSessionHasNoErrors();
        $this->actingAsPlayer($otherPlayer)->comment('Dari akun dua')->assertSessionHasErrors('body');

        $this->assertSame(1, NewsComment::query()->count());
    }

    public function test_at_most_five_comments_per_hour(): void
    {
        foreach (range(1, 5) as $number) {
            $this->actingAsPlayer()->comment("Komentar ke-{$number}")->assertSessionHasNoErrors();
            $this->travel(61)->seconds();
        }

        $this->actingAsPlayer()->comment('Komentar ke-6')->assertSessionHasErrors('body');
        $this->assertSame(5, NewsComment::query()->count());
    }

    public function test_duplicate_comment_is_rejected(): void
    {
        $this->actingAsPlayer()->comment('Gas main bareng')->assertSessionHasNoErrors();
        $this->travel(2)->minutes();

        $this->actingAsPlayer()->comment('Gas main bareng')->assertSessionHasErrors('body');
    }

    public function test_bots_are_rejected_by_the_honeypot_and_the_minimum_fill_time(): void
    {
        $this->actingAsPlayer()->comment('Spam bot', [StoreNewsCommentRequest::HONEYPOT_FIELD => 'https://spam.example'])
            ->assertSessionHasErrors('body');

        $this->actingAsPlayer()->comment('Terlalu cepat', [StoreNewsCommentRequest::TIMESTAMP_FIELD => StoreNewsCommentRequest::formToken()])
            ->assertSessionHasErrors('body');

        $this->actingAsPlayer()->comment('Token palsu', [StoreNewsCommentRequest::TIMESTAMP_FIELD => '123'])
            ->assertSessionHasErrors('body');

        $this->assertDatabaseCount('news_comments', 0);
    }

    public function test_staff_nicknames_cannot_be_used_by_players(): void
    {
        Setting::put(Setting::STAFF_NICKNAMES, "EverAdmin\nKael");
        $impostor = Player::factory()->create(['name' => 'everadmin']);

        $this->actingAsPlayer($impostor)->comment('Saya admin lho')->assertSessionHasErrors('body');

        $this->assertDatabaseCount('news_comments', 0);
    }

    public function test_blocked_nickname_or_ip_cannot_comment(): void
    {
        CommentBlock::query()->create(['type' => CommentBlockType::Nickname, 'value' => 'nalablu']);
        $this->actingAsPlayer()->comment('Halo')->assertSessionHasErrors('body');

        $otherPlayer = Player::factory()->create(['name' => 'AkunBaru']);
        CommentBlock::query()->create(['type' => CommentBlockType::Ip, 'value' => NewsComment::hashIp('10.0.0.9')]);
        $this->actingAsPlayer($otherPlayer)->comment('Halo', ip: '10.0.0.9')->assertSessionHasErrors('body');

        $this->assertDatabaseCount('news_comments', 0);
    }

    public function test_comments_cannot_be_posted_when_closed(): void
    {
        $this->post->update(['comments_enabled' => false]);

        $this->actingAsPlayer()->comment('Halo')->assertSessionHasErrors('body');
        $this->get(route('server.news.show', $this->post))->assertSee('Komentar untuk berita ini ditutup.');
    }

    public function test_comment_is_held_after_three_different_players_report_it(): void
    {
        $comment = NewsComment::factory()->for($this->post, 'post')->create();

        foreach (Player::factory()->count(3)->create() as $reporter) {
            $this->actingAsPlayer($reporter)->post(route('server.comments.report', $comment))->assertRedirect();
            $this->actingAsPlayer($reporter)->post(route('server.comments.report', $comment));
        }

        $comment->refresh();
        $this->assertSame(3, $comment->reports()->count());
        $this->assertSame(CommentStatus::Pending, $comment->status);
    }

    public function test_like_is_one_per_account_and_can_be_undone(): void
    {
        $this->actingAsPlayer()->postJson(route('server.news.like', $this->post))->assertExactJson(['liked' => true, 'count' => 1]);
        $this->actingAsPlayer()->postJson(route('server.news.like', $this->post))->assertExactJson(['liked' => false, 'count' => 0]);
        $this->actingAsPlayer()->postJson(route('server.news.like', $this->post))->assertExactJson(['liked' => true, 'count' => 1]);

        $comment = NewsComment::factory()->for($this->post, 'post')->create();
        $this->actingAsPlayer()->postJson(route('server.comments.like', $comment))->assertExactJson(['liked' => true, 'count' => 1]);

        $this->assertDatabaseCount('likes', 2);
    }

    public function test_guest_cannot_like(): void
    {
        $this->postJson(route('server.news.like', $this->post))->assertUnauthorized()->assertJson(['redirect' => route('server.store')]);

        $this->assertDatabaseCount('likes', 0);
    }

    public function test_only_visible_comments_and_staff_replies_are_shown(): void
    {
        $visible = NewsComment::factory()->for($this->post, 'post')->create(['body' => 'Komentar tampil']);
        NewsComment::factory()->for($this->post, 'post')->pending()->create(['body' => 'Komentar ditahan']);
        NewsComment::factory()->for($this->post, 'post')->hidden()->create(['body' => 'Komentar disembunyikan']);
        $visible->replies()->create([
            'news_post_id' => $this->post->id, 'author_name' => 'EverAdmin', 'is_staff' => true,
            'body' => 'Terima kasih sudah main!', 'status' => CommentStatus::Visible,
        ]);

        $this->get(route('server.news.show', $this->post))
            ->assertOk()
            ->assertSeeInOrder(['Komentar tampil', 'EverAdmin', 'Staff', 'Terima kasih sudah main!'])
            ->assertDontSee('Komentar ditahan')
            ->assertDontSee('Komentar disembunyikan');
    }
}
