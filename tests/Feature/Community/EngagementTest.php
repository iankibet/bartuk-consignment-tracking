<?php

namespace Tests\Feature\Community;

use App\Models\Community\Attachment;
use App\Models\Community\Post;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\User;
use App\Services\Community\Following;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EngagementTest extends TestCase
{
    use RefreshDatabase;

    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('community');
        $this->space = Space::query()->create(['name' => 'Study Hall', 'slug' => 'study-hall', 'access' => 'open']);
    }

    public function test_members_save_posts_and_see_them_in_their_saved_feed(): void
    {
        $first = $this->makePost($this->memberUser(), 'First post here');
        $second = $this->makePost($this->memberUser(), 'Second post here');
        $reader = $this->memberUser();

        $this->stream('community/posts', 'toggleBookmark', [], $reader, ['id' => $second->id])->assertOk()->assertJson(['bookmarked' => true]);
        $this->stream('community/posts', 'toggleBookmark', [], $reader, ['id' => $first->id])->assertOk();
        $this->stream('community/feed', 'list', [], $reader, ['saved' => 1])->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id) // most recently saved first
            ->assertJsonPath('data.0.bookmarked', true);

        $this->stream('community/posts', 'toggleBookmark', [], $reader, ['id' => $first->id])->assertJson(['bookmarked' => false]);
        $this->stream('community/feed', 'list', [], $reader, ['saved' => 1])->assertJsonCount(1, 'data');

        $outsider = User::factory()->create(['role' => 'client']);
        $this->stream('community/posts', 'toggleBookmark', [], $outsider, ['id' => $first->id])->assertForbidden();
    }

    public function test_followers_hear_about_replies_and_unfollowing_stops_it(): void
    {
        $author = $this->memberUser();
        $post = $this->makePost($author, 'A question for everyone');
        $watcher = $this->memberUser();
        $this->stream('community/posts', 'toggleFollow', [], $watcher, ['id' => $post->id])->assertJson(['following' => true]);

        $helper = $this->memberUser();
        $this->stream('community/answers', 'create', [$post->id], $helper, ['body' => '<p>Try this approach</p>'])->assertOk();

        $this->assertSame(['community_post_answered'], $this->notificationSlugs($author));
        $this->assertSame(['community_thread_activity'], $this->notificationSlugs($watcher));
        $this->assertSame([], $this->notificationSlugs($helper));
        $this->assertTrue(Following::isFollowing($helper, $post), 'repliers follow automatically');

        // The author mutes the thread; a comment then reaches only the helper (as a reply to their thread).
        $this->stream('community/posts', 'toggleFollow', [], $author, ['id' => $post->id])->assertJson(['following' => false]);
        $this->stream('community/comments', 'create', [], $watcher, ['target_type' => 'post', 'target_id' => $post->id, 'body' => 'Following along'])->assertOk();
        $this->assertCount(1, $this->notificationSlugs($author));
        $this->assertSame(['community_thread_activity'], $this->notificationSlugs($helper));
    }

    public function test_posts_carry_private_image_and_pdf_attachments(): void
    {
        $author = $this->memberUser();
        $response = $this->stream('community/posts', 'create', [], $author, [
            'space_id' => $this->space->id, 'type' => 'discussion', 'title' => 'My study wall', 'body' => '<p>Here is my setup for the week.</p>',
            'files' => [
                UploadedFile::fake()->image('wall.jpg', 640, 480),
                UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n%fake test pdf\n"),
            ],
        ])->assertOk();

        $files = $response->json('post.attachments');
        $this->assertCount(2, $files);
        $this->assertSame(['wall.jpg', true, 640], [$files[0]['name'], $files[0]['image'], $files[0]['width']]);
        $this->assertSame('application/pdf', $files[1]['mime']);
        Storage::disk('community')->assertExists(Attachment::query()->first()->path);

        $this->get($files[0]['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(strtok($files[0]['url'], '?'))->assertForbidden(); // unsigned
        $this->get($files[0]['url'].'x')->assertForbidden(); // tampered

        // Only readers are handed URLs.
        $postId = $response->json('post.id');
        $this->stream('community/posts', 'get', [$postId], User::factory()->create(['role' => 'client']))->assertForbidden();
        $this->stream('community/feed', 'list', [], $this->memberUser())->assertJsonPath('data.0.files_count', 2);
    }

    public function test_attachments_are_limited_by_type_count_and_content(): void
    {
        $author = $this->memberUser();
        $base = ['space_id' => $this->space->id, 'type' => 'discussion', 'title' => 'Attachments test', 'body' => '<p>Checking the limits here.</p>'];

        $this->stream('community/posts', 'create', [], $author, [...$base, 'files' => [UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')]])
            ->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->stream('community/posts', 'create', [], $author, [...$base, 'files' => [UploadedFile::fake()->createWithContent('fake.pdf', 'not really a pdf')]])
            ->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->stream('community/posts', 'create', [], $author, [...$base, 'files' => [UploadedFile::fake()->image('big.png')->size(11 * 1024)]])
            ->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->stream('community/posts', 'create', [], $author, [...$base, 'files' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.png"), range(1, 6))])
            ->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->assertSame(0, Post::query()->count());
    }

    public function test_only_the_author_or_a_moderator_removes_a_file(): void
    {
        $author = $this->memberUser();
        $postId = $this->stream('community/posts', 'create', [], $author, [
            'space_id' => $this->space->id, 'type' => 'tip', 'title' => 'Formula sheet', 'body' => '<p>Printable formula sheet.</p>',
            'files' => [UploadedFile::fake()->image('sheet.png')],
        ])->json('post.id');
        $attachment = Attachment::query()->where('post_id', $postId)->firstOrFail();

        $this->stream('community/attachments', 'destroy', [], $this->memberUser(), ['id' => $attachment->id])->assertForbidden();
        $this->stream('community/attachments', 'destroy', [], $author, ['id' => $attachment->id])->assertOk();
        $this->assertModelMissing($attachment);
        Storage::disk('community')->assertMissing($attachment->path);
    }

    /** @return array<int, string> */
    private function notificationSlugs(User $user): array
    {
        return DatabaseNotification::query()->where('notifiable_id', $user->id)->orderBy('created_at')->get()
            ->map(fn ($n) => $n->data['slug'] ?? $n->type)->all();
    }

    private function makePost(User $author, string $title): Post
    {
        $post = Post::query()->create([
            'space_id' => $this->space->id, 'user_id' => $author->id, 'type' => 'question',
            'title' => $title, 'body_html' => '<p>Body</p>', 'body_text' => 'Body', 'last_activity_at' => now(),
        ]);
        Following::follow($author, $post);

        return $post;
    }

    private function memberUser(): User
    {
        $user = User::factory()->create(['role' => 'client']);
        SpaceMember::query()->create(['space_id' => $this->space->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);

        return $user;
    }

    /**
     * Multipart like ShForm sends when a form has files.
     *
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, User $user, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->post('/api/streamline', ['stream' => $stream, 'action' => $action, 'params' => $params, ...$data], [
            'Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken,
            'Accept' => 'application/json',
        ]);
    }
}
