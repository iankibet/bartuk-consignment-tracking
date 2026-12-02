<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS003: roles (admin, agent staff, read-only client) and client visibility.
 */
class RolesAndClientsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_get_client_permissions_but_not_user_management(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);

        $permissions = $this->stream('auth/user', 'current', [], $this->tokenFor($staff))
            ->assertOk()
            ->json('user.permissions');

        $this->assertContains('clients.list', $permissions);
        $this->assertContains('clients.create', $permissions);
        $this->assertNotContains('clients.delete', $permissions);
        $this->assertNotContains('users.list', $permissions);
        $this->assertNotContains('departments.list', $permissions);
    }

    public function test_clients_have_no_back_office_permissions(): void
    {
        $client = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => Client::factory()->create()->id]);
        $token = $this->tokenFor($client);

        // read-only: they may list and open BLs (scoped to their client), nothing else
        $permissions = $this->stream('auth/user', 'current', [], $token)->json('user.permissions');
        sort($permissions);
        $this->assertSame(['bls', 'bls.list', 'bls.view', 'clearance', 'clearance.view', 'containers', 'containers.list', 'daily_reports', 'daily_reports.view', 'documents', 'documents.respond', 'documents.view'], $permissions);
        $this->stream('admin/clients', 'list', [], $token)->assertForbidden();
        $this->stream('admin/clients', 'create', [], $token, ['name' => 'Sneaky Ltd'])->assertForbidden();
        $this->stream('admin/users', 'list', [], $token)->assertForbidden();
    }

    public function test_staff_can_create_update_and_list_clients(): void
    {
        $token = $this->tokenFor(User::factory()->create(['role' => User::ROLE_STAFF]));

        $id = $this->stream('admin/clients', 'create', [], $token, [
            'name' => 'Mombasa Steel Importers',
            'kra_pin' => 'P051234567A',
            'report_emails' => ['imports@example.test', 'md@example.test'],
        ])
            ->assertOk()
            ->assertJsonPath('client.report_emails.1', 'md@example.test')
            ->json('client.id');

        $this->stream('admin/clients', 'update', [], $token, ['id' => $id, 'name' => 'Mombasa Steel Ltd', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('client.name', 'Mombasa Steel Ltd')
            ->assertJsonPath('client.is_active', false);

        User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $id]);

        $this->stream('admin/clients', 'list', [], $token)
            ->assertOk()
            ->assertJsonPath('data.data.0.name', 'Mombasa Steel Ltd')
            ->assertJsonPath('data.data.0.users_count', 1);

        $this->assertDatabaseHas('logs', ['slug' => 'client_created']);
        $this->assertDatabaseHas('logs', ['slug' => 'client_updated']);
    }

    public function test_client_validation_errors_are_field_keyed(): void
    {
        Client::factory()->create(['name' => 'Taken Ltd']);
        $token = $this->tokenFor(User::factory()->create(['role' => User::ROLE_STAFF]));

        $this->stream('admin/clients', 'create', [], $token, ['name' => 'Taken Ltd', 'report_emails' => ['not-an-email']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'report_emails.0']);
    }

    public function test_only_admins_delete_clients_and_never_one_with_logins(): void
    {
        $client = Client::factory()->create();
        $staffToken = $this->tokenFor(User::factory()->create(['role' => User::ROLE_STAFF]));
        $adminToken = $this->adminToken(['clients' => ['list', 'delete']]);

        $this->stream('admin/clients', 'destroy', [], $staffToken, ['id' => $client->id])->assertForbidden();

        $login = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $client->id]);
        $this->stream('admin/clients', 'destroy', [], $adminToken, ['id' => $client->id])->assertStatus(422);

        $login->delete();
        $this->stream('admin/clients', 'destroy', [], $adminToken, ['id' => $client->id])->assertOk();
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }

    public function test_visible_to_scopes_client_logins_to_their_own_client(): void
    {
        [$mine, $other] = Client::factory()->count(2)->create();
        $clientUser = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $mine->id]);
        $orphan = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => null]);
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->assertSame([$mine->id], Client::query()->visibleTo($clientUser)->pluck('id')->all());
        $this->assertSame([], Client::query()->visibleTo($orphan)->pluck('id')->all());
        $this->assertSame([], Client::query()->visibleTo(null)->pluck('id')->all());
        $this->assertCount(2, Client::query()->visibleTo($staff)->get());
        $this->assertCount(2, Client::query()->visibleTo($admin)->get());
        $this->assertNotContains($other->id, Client::query()->visibleTo($clientUser)->pluck('id')->all());
    }

    public function test_admin_creates_staff_and_client_logins(): void
    {
        $client = Client::factory()->create(['name' => 'Lakeside Foods']);
        $token = $this->adminToken(['users' => ['list', 'create', 'update']]);

        // a client login must name its client
        $this->stream('admin/users', 'create', [], $token, [
            'name' => 'Brian Otieno', 'email' => 'brian@example.test', 'role' => 'client', 'password' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);

        $this->stream('admin/users', 'create', [], $token, [
            'name' => 'Brian Otieno', 'email' => 'brian@example.test', 'role' => 'client',
            'client_id' => $client->id, 'password' => 'password123',
        ])->assertOk()->assertJsonPath('user.client_id', $client->id);

        // staff are never tied to a client, even if one is sent
        $this->stream('admin/users', 'create', [], $token, [
            'name' => 'Grace Mwende', 'email' => 'grace@example.test', 'role' => 'staff',
            'client_id' => $client->id, 'password' => 'password123',
        ])->assertOk()->assertJsonPath('user.client_id', null);

        // the Users screen cannot hand out the admin role
        $this->stream('admin/users', 'create', [], $token, [
            'name' => 'Eve', 'email' => 'eve@example.test', 'role' => 'admin', 'password' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['role']);

        $this->stream('admin/users', 'list', [], $token)
            ->assertOk()
            ->assertJsonFragment(['email' => 'brian@example.test', 'client' => 'Lakeside Foods']);

        $this->assertDatabaseHas('logs', ['slug' => 'user_created']);
        $this->assertTrue(User::query()->where('email', 'brian@example.test')->firstOrFail()->isClient());
    }

    public function test_users_screen_cannot_edit_administrators(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $this->adminToken(['users' => ['list', 'update']]);

        $this->stream('admin/users', 'update', [], $token, [
            'id' => $admin->id, 'name' => 'Renamed', 'email' => $admin->email, 'role' => 'staff',
        ])->assertNotFound();

        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_updating_a_login_keeps_the_password_unless_a_new_one_is_given(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_STAFF, 'password' => 'original-pass']);
        $token = $this->adminToken(['users' => ['update']]);

        $this->stream('admin/users', 'update', [], $token, [
            'id' => $staff->id, 'name' => 'Grace M.', 'email' => $staff->email, 'role' => 'staff', 'password' => '',
        ])->assertOk()->assertJsonPath('user.name', 'Grace M.');

        $this->stream('auth/guest', 'login', [], null, ['email' => $staff->email, 'password' => 'original-pass'])->assertOk();
    }

    /** @param  array<string, array<int, string>>  $modules */
    private function adminToken(array $modules): string
    {
        $department = Department::query()->create(['name' => 'Admins '.uniqid()]);

        foreach ($modules as $module => $permissions) {
            DepartmentPermission::query()->create([
                'department_id' => $department->id,
                'module' => $module,
                'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            ]);
        }

        return $this->tokenFor(User::factory()->create(['role' => 'admin', 'department_id' => $department->id]));
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, ?string $token, array $data = []): TestResponse
    {
        // each call authenticates afresh from its own token, as separate HTTP requests would
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => $stream,
            'action' => $action,
            'params' => $params,
            ...$data,
        ], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }
}
