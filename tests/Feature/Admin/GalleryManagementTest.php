<?php

namespace Tests\Feature\Admin;

use App\CommentBlockType;
use App\CommentStatus;
use App\GalleryMediaType;
use App\Models\CommentBlock;
use App\Models\GalleryAlbum;
use App\Models\GalleryComment;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Models\Server;
use App\Models\User;
use App\Services\WebpImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GalleryManagementTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        Storage::fake('public');
        $this->server = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'caption' => 'Kastil Lunaris karya NalaBlu',
            'builder_name' => 'NalaBlu',
            'status' => 'publish',
            'published_at' => '',
            'comments_mode' => 'open',
            ...$overrides,
        ];
    }

    private function postWithImages(int $count = 2): GalleryPost
    {
        $post = GalleryPost::factory()->for($this->server)->create();

        foreach (range(0, $count - 1) as $index) {
            $media = GalleryMedia::factory()->for($post, 'post')->create(['sort_order' => $index]);
            Storage::disk('public')->put($media->path, 'full');
            Storage::disk('public')->put($media->thumbnail_path, 'thumb');
        }

        return $post;
    }

    public function test_admin_pages_render(): void
    {
        $post = $this->postWithImages();
        GalleryAlbum::factory()->for($this->server)->create(['name' => 'Spawn']);

        $this->get(route('admin.gallery.index'))->assertOk()->assertSee($post->caption);
        $this->get(route('admin.gallery.create'))->assertOk()->assertSee('name="images[]"', false)->assertSee('Spawn');
        $this->get(route('admin.gallery.edit', $post))->assertOk()->assertSee('name="media['.$post->media->first()->id.'][remove]"', false);
        $this->get(route('admin.gallery-albums.index'))->assertOk()->assertSee('Spawn');
        $this->get(route('admin.gallery-comments.index'))->assertOk()->assertSee('Gallery');
    }

    public function test_uploaded_photos_are_compressed_to_webp_with_a_square_thumbnail_and_videos_follow(): void
    {
        $album = GalleryAlbum::factory()->for($this->server)->create();

        $this->post(route('admin.gallery.store'), $this->payload([
            'gallery_album_id' => $album->id,
            'images' => [UploadedFile::fake()->image('wide.jpg', 2400, 1200), UploadedFile::fake()->image('small.png', 800, 600)],
            'youtube_links' => "https://www.youtube.com/watch?v=MmB9b5njVbA\nhttps://youtu.be/dQw4w9WgXcQ?t=10",
        ]))->assertRedirect(route('admin.gallery.index'))->assertSessionHasNoErrors();

        $post = GalleryPost::query()->sole();
        $this->assertSame([$this->server->id, $album->id, 'NalaBlu'], [$post->server_id, $post->gallery_album_id, $post->builder_name]);
        $this->assertTrue($post->isPublished());
        $this->assertNull($post->comments_close_at);

        $media = $post->media;
        $this->assertSame(
            [GalleryMediaType::Image, GalleryMediaType::Image, GalleryMediaType::Youtube, GalleryMediaType::Youtube],
            $media->pluck('type')->all(),
        );
        $this->assertSame([null, null, 'MmB9b5njVbA', 'dQw4w9WgXcQ'], $media->pluck('youtube_id')->all());

        $disk = Storage::disk('public');
        $fullSize = getimagesizefromstring($disk->get($media[0]->path));
        $thumbnailSize = getimagesizefromstring($disk->get($media[0]->thumbnail_path));
        $this->assertSame([WebpImageStore::FULL_MAX_EDGE, 960, 'image/webp'], [$fullSize[0], $fullSize[1], $fullSize['mime']]);
        $this->assertSame([WebpImageStore::THUMBNAIL_SIZE, WebpImageStore::THUMBNAIL_SIZE, 'image/webp'], [$thumbnailSize[0], $thumbnailSize[1], $thumbnailSize['mime']]);
        $this->assertSame([800, 600], array_slice(getimagesizefromstring($disk->get($media[1]->path)), 0, 2));
    }

    public function test_post_needs_media_and_valid_youtube_links(): void
    {
        $this->post(route('admin.gallery.store'), $this->payload())->assertSessionHasErrors('images');
        $this->post(route('admin.gallery.store'), $this->payload(['youtube_links' => 'https://vimeo.com/123']))->assertSessionHasErrors('youtube_links');
        $this->post(route('admin.gallery.store'), $this->payload([
            'youtube_links' => 'MmB9b5njVbA',
            'comments_mode' => 'until',
            'comments_close_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ]))->assertSessionHasErrors('comments_close_at');

        $this->assertDatabaseCount('gallery_posts', 0);
    }

    public function test_update_reorders_removes_media_and_deletes_their_files(): void
    {
        $post = $this->postWithImages(3);
        [$first, $second, $third] = $post->media->all();

        $this->put(route('admin.gallery.update', $post), $this->payload([
            'media' => [
                $first->id => ['sort_order' => 5, 'remove' => '1'],
                $second->id => ['sort_order' => 9],
                $third->id => ['sort_order' => 1],
            ],
        ]))->assertRedirect(route('admin.gallery.index'))->assertSessionHasNoErrors();

        $this->assertSame([$third->id, $second->id], $post->media()->pluck('id')->all());
        Storage::disk('public')->assertMissing([$first->path, $first->thumbnail_path]);
        Storage::disk('public')->assertExists($second->path);
    }

    public function test_removing_every_media_is_rejected(): void
    {
        $post = $this->postWithImages(1);

        $this->put(route('admin.gallery.update', $post), $this->payload([
            'media' => [$post->media->first()->id => ['remove' => '1']],
        ]))->assertSessionHasErrors('images');

        $this->assertSame(1, $post->media()->count());
    }

    public function test_comment_window_can_be_opened_limited_and_closed(): void
    {
        $post = $this->postWithImages(1);

        $closeAt = now()->addDays(3)->startOfMinute();
        $this->put(route('admin.gallery.update', $post), $this->payload(['comments_mode' => 'until', 'comments_close_at' => $closeAt->format('Y-m-d\TH:i')]));
        $this->assertTrue($post->refresh()->comments_close_at->equalTo($closeAt));
        $this->assertSame('until', $post->commentsMode());

        $this->put(route('admin.gallery.update', $post), $this->payload(['comments_mode' => 'closed']));
        $this->assertFalse($post->refresh()->commentsAreOpen());

        $this->put(route('admin.gallery.update', $post), $this->payload(['comments_mode' => 'open']));
        $this->assertNull($post->refresh()->comments_close_at);
    }

    public function test_draft_is_not_published(): void
    {
        $this->post(route('admin.gallery.store'), $this->payload(['status' => 'draft', 'youtube_links' => 'MmB9b5njVbA']));

        $this->assertNull(GalleryPost::query()->sole()->published_at);
    }

    public function test_destroy_removes_post_files_comments_and_likes(): void
    {
        $post = $this->postWithImages(2);
        GalleryComment::factory()->for($post, 'post')->create();
        $paths = $post->media->pluck('path')->all();

        $this->delete(route('admin.gallery.destroy', $post))->assertRedirect(route('admin.gallery.index'));

        $this->assertModelMissing($post);
        $this->assertDatabaseCount('gallery_comments', 0);
        $this->assertDatabaseCount('gallery_media', 0);
        Storage::disk('public')->assertMissing($paths);
    }

    public function test_posts_and_albums_of_another_server_are_not_reachable(): void
    {
        $foreignPost = GalleryPost::factory()->create();
        $foreignAlbum = GalleryAlbum::factory()->create();

        $this->get(route('admin.gallery.edit', $foreignPost))->assertNotFound();
        $this->delete(route('admin.gallery-albums.destroy', $foreignAlbum))->assertNotFound();
        $this->post(route('admin.gallery.store'), $this->payload(['youtube_links' => 'MmB9b5njVbA', 'gallery_album_id' => $foreignAlbum->id]))
            ->assertSessionHasErrors('gallery_album_id');
    }

    public function test_albums_can_be_managed_and_deleting_keeps_posts(): void
    {
        $this->post(route('admin.gallery-albums.store'), ['name' => 'Build Pemain'])->assertSessionHasNoErrors();
        $this->post(route('admin.gallery-albums.store'), ['name' => 'Build Pemain'])->assertSessionHasErrors('slug');

        $album = GalleryAlbum::query()->sole();
        $this->assertSame(['build-pemain', $this->server->id], [$album->slug, $album->server_id]);

        $this->put(route('admin.gallery-albums.update', $album), ['name' => 'Karya Pemain', 'sort_order' => 4])->assertSessionHasNoErrors();
        $this->assertSame(['Karya Pemain', 'karya-pemain', 4], [$album->refresh()->name, $album->slug, $album->sort_order]);

        $post = GalleryPost::factory()->for($this->server)->create(['gallery_album_id' => $album->id]);
        $this->delete(route('admin.gallery-albums.destroy', $album))->assertRedirect(route('admin.gallery-albums.index'));

        $this->assertModelMissing($album);
        $this->assertNull($post->refresh()->gallery_album_id);
    }

    public function test_gallery_comments_can_be_moderated_replied_and_blocked(): void
    {
        $post = $this->postWithImages(1);
        $held = GalleryComment::factory()->for($post, 'post')->pending()->create(['author_name' => 'Spammer', 'body' => 'cek www.spam.com']);

        $this->get(route('admin.gallery-comments.index'))->assertOk()->assertSee('cek www.spam.com')->assertSee('postingan #'.$post->id);

        $this->post(route('admin.gallery-comments.approve', $held))->assertRedirect();
        $this->assertSame(CommentStatus::Visible, $held->refresh()->status);

        $this->post(route('admin.gallery-comments.reply', $held), ['author_name' => 'EverAdmin', 'body' => 'Jangan promosi ya'])->assertRedirect();
        $reply = $held->replies()->sole();
        $this->assertTrue($reply->is_staff);
        $this->assertSame(CommentStatus::Visible, $reply->status);

        $this->post(route('admin.gallery-comments.block', $held), ['type' => 'nickname', 'hide_existing' => '1'])->assertRedirect();
        $this->assertTrue(CommentBlock::query()->where('type', CommentBlockType::Nickname)->where('value', 'spammer')->exists());
        $this->assertSame(CommentStatus::Hidden, $held->refresh()->status);

        $this->delete(route('admin.gallery-comments.destroy', $held))->assertRedirect();
        $this->assertDatabaseCount('gallery_comments', 0);
    }
}
