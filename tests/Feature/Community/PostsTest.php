<?php

namespace Tests\Feature\Community;

use App\Models\Community\Answer;
use App\Models\Community\Post;
use App\Models\Community\Profile;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\Community\Tag;
use App\Models\User;
use App\Services\Community\Following;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

class PostsTest extends TestCase
{
    use RefreshDatabase;

    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();
        $this->space = Space::query()->create(['name' => 'Study Hall', 'slug' => 'study-hall', 'access' => 'open']);
    }

    public function test_member_posts_a_question_with_sanitized_body_and_tags(): void
    {
        $token = $this->member($user);

        $response = $this->stream('community/posts', 'create', [], $token, [
            'space_id' => $this->space->id, 'type' => 'question', 'title' => 'How do I pace the math section?',
            'body' => '<p>I keep running out of time.</p><script>alert(1)</script>',
            'tags' => ['Math', 'timing', 'math'],
        ])->assertOk();

        $postId = $response->json('post.id');
        $post = Post::query()->findOrFail($postId);
        $this->assertStringNotContainsString('<script', $post->body_html);
        $this->assertSame('I keep running out of time.', $post->body_text);
        $this->assertEqualsCanonicalizing(['math', 'timing'], $post->tags()->pluck('slug')->all());
        $this->assertSame(1, Tag::query()->where('slug', 'math')->value('posts_count'));
        $response->assertJsonPath('post.author', Profile::query()->where('user_id', $user->id)->value('alias'));
        $this->assertArrayNotHasKey('user_id', $response->json('post'));
    }

    public function test_non_members_cannot_post_or_read(): void
    {
        $post = $this->makePost($this->memberUser());
        $outsider = User::factory()->create(['role' => 'client'])->createToken('t')->plainTextToken;

        $this->stream('community/posts', 'create', [], $outsider, [
            'space_id' => $this->space->id, 'type' => 'discussion', 'title' => 'Hello everyone', 'body' => '<p>Hi there all</p>',
        ])->assertForbidden();
        $this->stream('community/posts', 'get', [$post->id], $outsider)->assertForbidden();
        $this->stream('community/feed', 'list', [$this->space->slug], $outsider)->assertForbidden();
        $this->stream('community/feed', 'list', [], $outsider)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_feed_only_includes_joined_spaces_and_filters(): void
    {
        $author = $this->memberUser();
        $question = $this->makePost($author, ['type' => 'question', 'title' => 'Unanswered question here']);
        $this->makePost($author, ['type' => 'tip', 'title' => 'A useful tip for everyone']);
        $other = Space::query()->create(['name' => 'Other', 'slug' => 'other', 'access' => 'open']);
        Post::query()->create(['space_id' => $other->id, 'user_id' => $author->id, 'type' => 'discussion', 'title' => 'Elsewhere', 'body_html' => '<p>x</p>', 'body_text' => 'x', 'last_activity_at' => now()]);

        $token = $this->member($reader);
        $this->stream('community/feed', 'list', [], $token)->assertOk()->assertJsonCount(2, 'data');
        $this->stream('community/feed', 'list', [], $token, ['filter' => 'unanswered'])
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $question->id);
        $this->stream('community/feed', 'list', [], $token, ['q' => 'useful'])
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'tip');
    }

    public function test_answer_accept_flow_and_notifications(): void
    {
        $asker = $this->memberUser();
        $question = $this->makePost($asker, ['type' => 'question']);
        $token = $this->member($helper);

        $this->stream('community/answers', 'create', [$question->id], $token, ['body' => '<p>Skip hard ones and come back.</p>'])->assertOk();
        $answer = Answer::query()->firstOrFail();
        $this->assertSame(1, $question->fresh()->answers_count);
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $asker->id)->count());

        // The helper cannot accept their own answer on someone else's question.
        $this->stream('community/answers', 'accept', [], $token, ['id' => $answer->id])->assertForbidden();

        $askerToken = $asker->createToken('t')->plainTextToken;
        $this->stream('community/answers', 'accept', [], $askerToken, ['id' => $answer->id])->assertOk();
        $this->assertSame($answer->id, $question->fresh()->accepted_answer_id);
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $helper->id)->count());

        $this->stream('community/posts', 'get', [$question->id], $askerToken)
            ->assertJsonPath('post.answers.0.accepted', true)
            ->assertJsonPath('post.can_accept', true);
    }

    public function test_votes_toggle_and_own_posts_cannot_be_voted(): void
    {
        $author = $this->memberUser();
        $post = $this->makePost($author);
        $token = $this->member();

        $this->stream('community/votes', 'toggle', ['post', $post->id], $token)->assertOk()->assertJson(['voted' => true, 'score' => 1]);
        $this->stream('community/votes', 'toggle', ['post', $post->id], $token)->assertOk()->assertJson(['voted' => false, 'score' => 0]);
        $this->stream('community/votes', 'toggle', ['post', $post->id], $author->createToken('t')->plainTextToken)->assertStatus(422);
    }

    public function test_locked_posts_block_members_but_not_moderators(): void
    {
        $post = $this->makePost($this->memberUser(), ['locked_at' => now()]);
        $memberToken = $this->member();
        $this->stream('community/comments', 'create', [], $memberToken, ['target_type' => 'post', 'target_id' => $post->id, 'body' => 'Nice one'])
            ->assertForbidden();

        $modToken = $this->member($moderator);
        SpaceMember::query()->where('user_id', $moderator->id)->update(['role' => 'moderator']);
        $this->stream('community/comments', 'create', [], $modToken, ['target_type' => 'post', 'target_id' => $post->id, 'body' => 'Locking this thread'])
            ->assertOk();
        $this->assertSame(1, $post->fresh()->comments_count);
    }

    public function test_only_moderators_post_announcements_and_pin(): void
    {
        $token = $this->member();
        $this->stream('community/posts', 'create', [], $token, [
            'space_id' => $this->space->id, 'type' => 'announcement', 'title' => 'Big news today', 'body' => '<p>Something big</p>',
        ])->assertForbidden();

        $post = $this->makePost($this->memberUser());
        $this->stream('community/posts', 'togglePin', [], $token, ['id' => $post->id])->assertForbidden();
    }

    public function test_authors_edit_their_own_posts_and_moderators_remove_any(): void
    {
        $authorToken = $this->member($author);
        $post = $this->makePost($author);
        $otherToken = $this->member();

        $payload = ['id' => $post->id, 'type' => 'discussion', 'title' => 'Updated title here', 'body' => '<p>Updated body text</p>'];
        $this->stream('community/posts', 'update', [], $otherToken, $payload)->assertForbidden();
        $this->stream('community/posts', 'update', [], $authorToken, $payload)->assertOk()->assertJsonPath('post.edited', true);

        $modToken = $this->member($moderator);
        SpaceMember::query()->where('user_id', $moderator->id)->update(['role' => 'moderator']);
        $this->stream('community/posts', 'destroy', [], $modToken, ['id' => $post->id])->assertOk();
        $this->assertSoftDeleted('community_posts', ['id' => $post->id]);
        $this->assertDatabaseHas('logs', ['slug' => 'community_post_removed']);
    }

    public function test_restricted_members_cannot_post(): void
    {
        $token = $this->member($user);
        Profile::query()->where('user_id', $user->id)->update(['restricted_until' => now()->addDay()]);

        $this->stream('community/posts', 'create', [], $token, [
            'space_id' => $this->space->id, 'type' => 'discussion', 'title' => 'Trying to post', 'body' => '<p>Hello there</p>',
        ])->assertForbidden();
    }

    public function test_empty_rich_text_is_rejected(): void
    {
        $this->stream('community/posts', 'create', [], $this->member(), [
            'space_id' => $this->space->id, 'type' => 'discussion', 'title' => 'Empty body post', 'body' => '<p><script>x</script></p>',
        ])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    /** @param  array<string, mixed>  $attributes */
    private function makePost(User $author, array $attributes = []): Post
    {
        return tap(Post::query()->create([
            'space_id' => $this->space->id, 'user_id' => $author->id, 'type' => 'discussion',
            'title' => 'A discussion post', 'body_html' => '<p>Body</p>', 'body_text' => 'Body', 'last_activity_at' => now(),
            ...$attributes,
        ]), fn (Post $post) => Following::follow($author, $post));
    }

    private function memberUser(): User
    {
        $user = User::factory()->create(['role' => 'client']);
        SpaceMember::query()->create(['space_id' => $this->space->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);

        return $user;
    }

    private function member(?User &$user = null): string
    {
        $user = $this->memberUser();

        return $user->createToken('t')->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, ?string $token, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => $stream, 'action' => $action, 'params' => $params, ...$data,
        ], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }
}
