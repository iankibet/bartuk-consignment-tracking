<?php

namespace Tests\Feature\Community;

use App\Events\Community\ThreadUpdated;
use App\Models\Community\Answer;
use App\Models\Community\ModerationAction;
use App\Models\Community\Post;
use App\Models\Community\Profile;
use App\Models\Community\Report;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\User;
use App\Services\Community\Moderation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use RefreshDatabase;

    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();
        $this->space = Space::query()->create(['name' => 'Study Hall', 'slug' => 'study-hall', 'access' => 'open']);
    }

    public function test_members_report_others_but_not_themselves_and_moderators_are_told(): void
    {
        $moderator = $this->memberUser('moderator');
        $author = $this->memberUser();
        $post = $this->makePost($author);

        $this->stream('community/reports', 'create', [], $this->token($author), ['target_type' => 'post', 'target_id' => $post->id, 'reason' => 'spam'])
            ->assertStatus(422);

        $reporter = $this->memberUser();
        $this->stream('community/reports', 'create', [], $this->token($reporter), ['target_type' => 'post', 'target_id' => $post->id, 'reason' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->stream('community/reports', 'create', [], $this->token($reporter), ['target_type' => 'post', 'target_id' => $post->id, 'reason' => 'spam', 'note' => 'Selling things'])
            ->assertOk();
        // Reporting again updates the same report instead of stacking.
        $this->stream('community/reports', 'create', [], $this->token($reporter), ['target_type' => 'post', 'target_id' => $post->id, 'reason' => 'unkind'])
            ->assertOk();

        $this->assertSame(1, Report::query()->count());
        $this->assertSame('unkind', Report::query()->value('reason'));
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $moderator->id)->count());
    }

    public function test_enough_reports_hide_an_answer_until_a_moderator_dismisses_them(): void
    {
        $moderator = $this->memberUser('moderator');
        $post = $this->makePost($this->memberUser());
        $helper = $this->memberUser();
        $answer = Answer::query()->create(['post_id' => $post->id, 'user_id' => $helper->id, 'body_html' => '<p>Hi</p>', 'body_text' => 'Hi']);
        $post->refreshCounts();

        foreach (range(1, Moderation::AUTO_HIDE_REPORTS) as $i) {
            $this->stream('community/reports', 'create', [], $this->token($this->memberUser()), ['target_type' => 'answer', 'target_id' => $answer->id, 'reason' => 'spam'])->assertOk();
        }
        $this->assertTrue($answer->fresh()->isHidden());
        $this->assertSame(0, $post->fresh()->answers_count);

        // Other members no longer see it; its author does, flagged as hidden.
        $this->stream('community/posts', 'get', [$post->id], $this->token($this->memberUser()))->assertJsonCount(0, 'post.answers');
        $this->stream('community/posts', 'get', [$post->id], $this->token($helper))
            ->assertJsonCount(1, 'post.answers')->assertJsonPath('post.answers.0.hidden', true);

        $modToken = $this->token($moderator);
        $this->stream('community/moderation', 'queue', [], $modToken)->assertOk()
            ->assertJsonPath('data.total', Moderation::AUTO_HIDE_REPORTS)
            ->assertJsonPath('data.data.0.item.hidden', true);

        $reportId = Report::query()->value('id');
        $this->stream('community/moderation', 'resolve', [], $modToken, ['id' => $reportId, 'resolution' => 'dismissed'])->assertOk();
        $this->assertFalse($answer->fresh()->isHidden());
        $this->assertSame(0, Report::query()->where('status', 'open')->count());
        $this->assertSame(1, $post->fresh()->answers_count);
        $this->assertSame(['hidden', 'reports_dismissed', 'restored'], ModerationAction::query()->orderBy('id')->pluck('action')->all());
        $this->assertNull(ModerationAction::query()->where('action', 'hidden')->value('actor_id'));
    }

    public function test_only_moderators_hide_and_hidden_posts_leave_the_feed(): void
    {
        $author = $this->memberUser();
        $post = $this->makePost($author);
        $member = $this->memberUser();
        $payload = ['target_type' => 'post', 'target_id' => $post->id, 'reason' => 'Off topic here'];

        $this->stream('community/moderation', 'hide', [], $this->token($member), $payload)->assertForbidden();
        $this->stream('community/moderation', 'hide', [], $this->token($this->memberUser('moderator')), $payload)->assertOk();

        $this->stream('community/feed', 'list', [], $this->token($member))->assertJsonCount(0, 'data');
        $this->stream('community/posts', 'get', [$post->id], $this->token($member))->assertNotFound();
        $this->stream('community/posts', 'get', [$post->id], $this->token($author))->assertOk()
            ->assertJsonPath('post.hidden', true)->assertJsonPath('post.hidden_reason', 'Off topic here');
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $author->id)->count());
    }

    public function test_moderators_cannot_review_other_spaces(): void
    {
        $other = Space::query()->create(['name' => 'Other', 'slug' => 'other', 'access' => 'open']);
        $elsewhere = Post::query()->create(['space_id' => $other->id, 'user_id' => $this->memberUser()->id, 'type' => 'discussion', 'title' => 'Elsewhere', 'body_html' => '<p>x</p>', 'body_text' => 'x']);
        $modToken = $this->token($this->memberUser('moderator'));

        $this->stream('community/moderation', 'hide', [], $modToken, ['target_type' => 'post', 'target_id' => $elsewhere->id])->assertForbidden();
        $this->stream('community/moderation', 'queue', [], $this->token($this->memberUser()))->assertForbidden();
    }

    public function test_staff_restrict_lift_and_reveal_with_an_audit_trail(): void
    {
        $member = $this->memberUser();
        $profile = Profile::query()->where('user_id', $member->id)->firstOrFail();
        $staff = $this->adminToken();

        $this->stream('admin/community-moderation', 'restrict', [], $this->token($this->memberUser()), ['id' => $profile->id, 'days' => 3, 'reason' => 'Repeated spam'])
            ->assertForbidden();
        $this->stream('admin/community-moderation', 'restrict', [], $staff, ['id' => $profile->id, 'days' => 5, 'reason' => 'Repeated spam'])
            ->assertUnprocessable();
        $this->stream('admin/community-moderation', 'restrict', [], $staff, ['id' => $profile->id, 'days' => 3, 'reason' => 'Repeated spam'])->assertOk();
        $this->assertTrue($profile->fresh()->isRestricted());
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $member->id)->count());

        $this->stream('community/posts', 'create', [], $this->token($member), [
            'space_id' => $this->space->id, 'type' => 'discussion', 'title' => 'Trying to post', 'body' => '<p>Hello there friends</p>',
        ])->assertForbidden();

        $this->stream('admin/community-moderation', 'members', [], $staff, ['status' => 'restricted'])->assertOk()
            ->assertJsonPath('data.data.0.alias', $profile->alias)->assertJsonMissingPath('data.data.0.user_id');
        $this->stream('admin/community-moderation', 'reveal', [], $staff, ['id' => $profile->id])->assertOk()
            ->assertJsonPath('person.email', $member->email);
        $this->stream('admin/community-moderation', 'lift', [], $staff, ['id' => $profile->id])->assertOk();
        $this->assertFalse($profile->fresh()->isRestricted());

        $this->stream('admin/community-moderation', 'audit', [], $staff)->assertOk()
            ->assertJsonPath('data.data.0.action', 'restriction_lifted')
            ->assertJsonPath('data.data.1.action', 'identity_revealed')
            ->assertJsonPath('data.data.2.subject', $profile->alias);
    }

    public function test_thread_changes_broadcast_a_hint(): void
    {
        Event::fake([ThreadUpdated::class]);
        $post = $this->makePost($this->memberUser());

        $this->stream('community/answers', 'create', [$post->id], $this->token($this->memberUser()), ['body' => '<p>Here is an idea</p>'])->assertOk();

        Event::assertDispatched(ThreadUpdated::class, fn (ThreadUpdated $e) => $e->postId === $post->id
            && $e->change === 'answer.created'
            && $e->broadcastOn()->name === 'private-community.post.'.$post->id
            && ! array_key_exists('body', $e->broadcastWith()));
    }

    public function test_only_readers_may_listen_to_a_thread(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        // Channels were registered on the test env's null broadcaster at boot.
        require base_path('routes/channels.php');
        $post = $this->makePost($this->memberUser());
        $hidden = $this->makePost($this->memberUser(), ['hidden_at' => now()]);
        $listen = fn (Post $p, User $user) => $this->withToken($this->token($user))
            ->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-community.post.'.$p->id]);

        $member = $this->memberUser();
        $listen($post, $member)->assertOk()->assertJsonStructure(['auth']);
        $this->app['auth']->forgetGuards();
        $listen($hidden, $member)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $listen($post, User::factory()->create(['role' => 'client']))->assertForbidden();
    }

    /** @param  array<string, mixed>  $attributes */
    private function makePost(User $author, array $attributes = []): Post
    {
        return Post::query()->create([
            'space_id' => $this->space->id, 'user_id' => $author->id, 'type' => 'discussion',
            'title' => 'A discussion post', 'body_html' => '<p>Body</p>', 'body_text' => 'Body', 'last_activity_at' => now(),
            ...$attributes,
        ]);
    }

    private function memberUser(string $role = 'member'): User
    {
        $user = User::factory()->create(['role' => 'client']);
        SpaceMember::query()->create(['space_id' => $this->space->id, 'user_id' => $user->id, 'status' => 'active', 'role' => $role, 'joined_at' => now()]);

        return $user;
    }

    private function token(User $user): string
    {
        return $user->createToken('t')->plainTextToken;
    }

    private function adminToken(): string
    {
        $department = Department::query()->create(['name' => 'Community Team']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id,
            'module' => 'community_admin',
            'permissions' => json_encode(['members', 'members.list', 'members.manage', 'moderation', 'moderation.members', 'moderation.restrict', 'moderation.reveal', 'moderation.audit'], JSON_THROW_ON_ERROR),
        ]);

        return User::factory()->create(['role' => 'admin', 'department_id' => $department->id])->createToken('t')->plainTextToken;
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
