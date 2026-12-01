<?php

namespace Tests\Feature\Community;

use App\Models\Community\Entitlement;
use App\Models\Community\Profile;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

class SpacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_join_and_leave_an_open_space(): void
    {
        $space = $this->space(['access' => 'open']);
        $token = $this->clientToken($user);

        $this->stream('community/spaces', 'join', [$space->id], $token)
            ->assertOk()->assertJsonPath('join_state', 'member');

        $this->assertDatabaseHas('community_space_members', ['space_id' => $space->id, 'user_id' => $user->id, 'status' => 'active']);
        $this->assertSame(1, $space->fresh()->members_count);
        $this->assertNotNull(Profile::query()->where('user_id', $user->id)->value('alias'));

        $this->stream('community/spaces', 'directory', [], $token)
            ->assertOk()->assertJsonPath('spaces.0.join_state', 'member');

        $this->stream('community/spaces', 'leave', [$space->id], $token)
            ->assertOk()->assertJsonPath('join_state', 'join');
        $this->assertSame(0, $space->fresh()->members_count);
    }

    public function test_request_space_needs_approval_and_notifies(): void
    {
        $space = $this->space(['access' => 'request']);
        $moderator = User::factory()->create(['role' => 'client']);
        SpaceMember::query()->create(['space_id' => $space->id, 'user_id' => $moderator->id, 'status' => 'active', 'role' => 'moderator', 'joined_at' => now()]);

        $token = $this->clientToken($user);
        $this->stream('community/spaces', 'join', [$space->id], $token)
            ->assertOk()->assertJsonPath('join_state', 'pending');
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $moderator->id)->count());

        // Pending members can't see inside yet.
        $this->stream('community/spaces', 'members', [$space->id], $token)->assertForbidden();

        $membership = SpaceMember::query()->where('user_id', $user->id)->firstOrFail();
        $this->stream('admin/community-spaces', 'approveMember', [], $this->adminToken(), ['id' => $membership->id])
            ->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame('active', $membership->fresh()->status);
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $user->id)->count());
        $this->stream('community/spaces', 'members', [$space->id], $token)
            ->assertOk()->assertJsonCount(2, 'data.data');
    }

    public function test_entitlement_space_is_locked_without_a_grant(): void
    {
        $space = $this->space(['access' => 'entitlement', 'entitlement_keys' => ['prepsaret:course:5500']]);
        $token = $this->clientToken($user);

        $this->stream('community/spaces', 'directory', [], $token)
            ->assertJsonPath('spaces.0.join_state', 'locked');
        $this->stream('community/spaces', 'join', [$space->id], $token)->assertForbidden();

        Entitlement::query()->create(['user_id' => $user->id, 'provider' => 'prepsaret', 'key' => 'course:5500', 'granted_at' => now()]);

        $this->stream('community/spaces', 'join', [$space->id], $token)
            ->assertOk()->assertJsonPath('join_state', 'member');
    }

    public function test_revoked_entitlement_does_not_unlock(): void
    {
        $space = $this->space(['access' => 'entitlement', 'entitlement_keys' => ['prepsaret:course:5500']]);
        $token = $this->clientToken($user);
        Entitlement::query()->create(['user_id' => $user->id, 'provider' => 'prepsaret', 'key' => 'course:5500', 'granted_at' => now(), 'revoked_at' => now()]);

        $this->stream('community/spaces', 'join', [$space->id], $token)->assertForbidden();
    }

    public function test_archived_spaces_are_hidden_from_non_members(): void
    {
        $space = $this->space(['status' => 'archived']);
        $token = $this->clientToken();

        $this->stream('community/spaces', 'directory', [], $token)->assertJsonCount(0, 'spaces');
        $this->stream('community/spaces', 'get', [$space->slug], $token)->assertNotFound();
        $this->stream('community/spaces', 'join', [$space->id], $token)->assertForbidden();
    }

    public function test_member_list_shows_aliases_not_real_names(): void
    {
        $space = $this->space();
        $token = $this->clientToken($user);
        $this->stream('community/spaces', 'join', [$space->id], $token)->assertOk();

        $response = $this->stream('community/spaces', 'members', [$space->id], $token)->assertOk();
        $row = $response->json('data.data.0');
        $this->assertArrayHasKey('alias', $row);
        $this->assertArrayNotHasKey('name', $row);
        $this->assertArrayNotHasKey('email', $row);
    }

    public function test_member_can_change_alias_with_validation(): void
    {
        Profile::query()->create(['user_id' => User::factory()->create()->id, 'alias' => 'taken-name']);
        $token = $this->clientToken();

        $this->stream('community/profile', 'update', [], $token, ['alias' => 'taken-name'])
            ->assertUnprocessable()->assertJsonValidationErrors('alias');
        $this->stream('community/profile', 'update', [], $token, ['alias' => 'has spaces'])
            ->assertUnprocessable()->assertJsonValidationErrors('alias');
        $this->stream('community/profile', 'update', [], $token, ['alias' => 'study-buddy', 'bio' => 'Hi!'])
            ->assertOk()->assertJsonPath('profile.alias', 'study-buddy');
    }

    public function test_admin_creates_space_with_generated_slug_and_key_validation(): void
    {
        $token = $this->adminToken();

        $this->stream('admin/community-spaces', 'create', [], $token, ['name' => 'GED Prep', 'access' => 'entitlement'])
            ->assertUnprocessable()->assertJsonValidationErrors('entitlement_keys');

        $this->stream('admin/community-spaces', 'create', [], $token, [
            'name' => 'GED Prep', 'access' => 'entitlement', 'entitlement_keys' => "prepsaret:course:5500\nprepsaret:course:5545",
        ])->assertOk()
            ->assertJsonPath('space.slug', 'ged-prep')
            ->assertJsonPath('space.entitlement_keys', ['prepsaret:course:5500', 'prepsaret:course:5545']);

        $this->stream('admin/community-spaces', 'create', [], $token, ['name' => 'GED Prep', 'access' => 'open'])
            ->assertOk()->assertJsonPath('space.slug', 'ged-prep-2');

        $this->stream('admin/community-spaces', 'list', [], $token)->assertOk()->assertJsonCount(2, 'data.data');
        $this->assertDatabaseHas('logs', ['slug' => 'community_space_created']);
    }

    public function test_spaces_default_to_members_only_and_connected_access_cannot_be_public(): void
    {
        $token = $this->adminToken();

        $this->stream('admin/community-spaces', 'create', [], $token, ['name' => 'Tips', 'access' => 'open'])
            ->assertOk()->assertJsonPath('space.visibility', 'members');
        $this->stream('admin/community-spaces', 'create', [], $token, ['name' => 'Open Tips', 'access' => 'open', 'visibility' => 'public'])
            ->assertOk()->assertJsonPath('space.visibility', 'public');
        $this->stream('admin/community-spaces', 'create', [], $token, [
            'name' => 'Course', 'access' => 'entitlement', 'visibility' => 'public', 'entitlement_keys' => 'prepsaret:course:5500',
        ])->assertUnprocessable()->assertJsonValidationErrors('visibility');
    }

    public function test_admin_can_promote_a_moderator_who_then_moderates(): void
    {
        $space = $this->space();
        $token = $this->clientToken($user);
        $this->stream('community/spaces', 'join', [$space->id], $token)->assertOk();
        $membership = SpaceMember::query()->where('user_id', $user->id)->firstOrFail();

        $this->stream('admin/community-spaces', 'toggleModerator', [], $this->adminToken(), ['id' => $membership->id])
            ->assertOk();

        $this->stream('community/spaces', 'get', [$space->slug], $token)
            ->assertOk()->assertJsonPath('space.can_moderate', true);
    }

    public function test_clients_cannot_use_admin_stream(): void
    {
        $this->stream('admin/community-spaces', 'list', [], $this->clientToken())->assertForbidden();
    }

    /** @param  array<string, mixed>  $attributes */
    private function space(array $attributes = []): Space
    {
        return Space::query()->create([
            'name' => 'Study Hall', 'slug' => 'study-hall-'.Space::query()->count(), 'access' => 'open', 'status' => 'active',
            ...$attributes,
        ]);
    }

    private function clientToken(?User &$user = null): string
    {
        $user = User::factory()->create(['role' => 'client']);

        return $user->createToken('t')->plainTextToken;
    }

    private function adminToken(): string
    {
        $department = Department::query()->create(['name' => 'Community Team']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id,
            'module' => 'community_admin',
            'permissions' => json_encode(['spaces', 'spaces.list', 'spaces.create', 'spaces.update', 'members', 'members.list', 'members.manage'], JSON_THROW_ON_ERROR),
        ]);

        return User::factory()->create(['role' => 'admin', 'department_id' => $department->id])
            ->createToken('t')->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, ?string $token, array $data = [])
    {
        // Tests switch between users; drop the guard's cached user between requests.
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => $stream,
            'action' => $action,
            'params' => $params,
            ...$data,
        ], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }
}
