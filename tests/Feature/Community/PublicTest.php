<?php

namespace Tests\Feature\Community;

use App\Models\Community\Answer;
use App\Models\Community\Attachment;
use App\Models\Community\Post;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicTest extends TestCase
{
    use RefreshDatabase;

    private Space $open;

    private Space $private;

    protected function setUp(): void
    {
        parent::setUp();
        $this->open = Space::query()->create(['name' => 'Study Tips', 'slug' => 'study-tips', 'access' => 'open', 'visibility' => 'public', 'description' => 'Tips for everyone']);
        $this->private = Space::query()->create(['name' => 'Exam Prep', 'slug' => 'exam-prep', 'access' => 'request', 'description' => 'Members only']);
    }

    public function test_visitors_see_the_overview_without_signing_in(): void
    {
        $this->makePost($this->open, 'Public tip about flashcards');
        $this->makePost($this->private, 'Private exam worry');
        $this->makePost($this->open, 'Hidden one', ['hidden_at' => now()]);

        $response = $this->guest('overview')->assertOk()
            ->assertJsonPath('stats.spaces', 2)
            ->assertJsonCount(2, 'spaces')
            ->assertJsonCount(1, 'recent')
            ->assertJsonPath('recent.0.title', 'Public tip about flashcards')
            ->assertJsonPath('indexable', true);

        $private = collect($response->json('spaces'))->firstWhere('slug', 'exam-prep');
        $this->assertFalse($private['public']);
        $this->assertNull($private['posts_count']);
        $this->assertStringNotContainsString('Private exam worry', $response->getContent());
        $this->assertStringNotContainsString('user_id', $response->getContent());
    }

    public function test_visitors_read_public_posts_but_not_private_ones(): void
    {
        $public = $this->makePost($this->open, 'How I plan my week');
        $helper = $this->member($this->open);
        Answer::query()->create(['post_id' => $public->id, 'user_id' => $helper->id, 'body_html' => '<p>Nice</p>', 'body_text' => 'Nice']);
        Answer::query()->create(['post_id' => $public->id, 'user_id' => $helper->id, 'body_html' => '<p>Spam</p>', 'body_text' => 'Spam', 'hidden_at' => now()]);
        Attachment::query()->create(['user_id' => $public->user_id, 'attachable_type' => 'post', 'attachable_id' => $public->id, 'post_id' => $public->id,
            'disk' => 'community', 'path' => 'x/y.png', 'original_name' => 'y.png', 'mime' => 'image/png', 'size' => 10]);

        $this->guest('post', [$public->id])->assertOk()
            ->assertJsonPath('locked', false)
            ->assertJsonPath('post.title', 'How I plan my week')
            ->assertJsonCount(1, 'post.answers')
            ->assertJsonPath('post.files_count', 1)
            ->assertJsonMissingPath('post.attachments')
            ->assertJsonMissingPath('post.can_edit');

        $private = $this->makePost($this->private, 'Secret title');
        $locked = $this->guest('post', [$private->id])->assertOk()->assertJsonPath('locked', true)->assertJsonPath('space.slug', 'exam-prep');
        $this->assertStringNotContainsString('Secret title', $locked->getContent());

        $this->guest('post', [$this->makePost($this->open, 'Removed', ['hidden_at' => now()])->id])->assertNotFound();
        $this->guest('feed', ['exam-prep'])->assertForbidden();
        $this->guest('feed', ['study-tips'])->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_connected_access_spaces_are_never_public(): void
    {
        $gated = Space::query()->create(['name' => 'Course 5500', 'slug' => 'course', 'access' => 'entitlement', 'visibility' => 'public', 'entitlement_keys' => ['prepsaret:course:5500']]);
        $post = $this->makePost($gated, 'Paid content');

        $this->assertFalse($gated->isPublic());
        $this->guest('post', [$post->id])->assertJsonPath('locked', true);
        $this->guest('feed')->assertJsonCount(0, 'data');
    }

    public function test_guests_still_cannot_reach_member_streams(): void
    {
        $this->postJson('/api/streamline', ['stream' => 'community/feed', 'action' => 'list'])->assertUnauthorized();
        $this->postJson('/api/streamline', ['stream' => 'community/posts', 'action' => 'toggleBookmark', 'id' => 1])->assertUnauthorized();
    }

    /** @param  array<string, mixed>  $attributes */
    private function makePost(Space $space, string $title, array $attributes = []): Post
    {
        return Post::query()->create([
            'space_id' => $space->id, 'user_id' => $this->member($space)->id, 'type' => 'discussion',
            'title' => $title, 'body_html' => '<p>Body text</p>', 'body_text' => 'Body text', 'last_activity_at' => now(), ...$attributes,
        ]);
    }

    private function member(Space $space): User
    {
        $user = User::factory()->create(['role' => 'client']);
        SpaceMember::query()->create(['space_id' => $space->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);

        return $user;
    }

    /** @param  array<int, mixed>  $params */
    private function guest(string $action, array $params = [])
    {
        return $this->postJson('/api/streamline', ['stream' => 'community/public', 'action' => $action, 'params' => $params]);
    }
}
