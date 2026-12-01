<?php

namespace Tests\Feature;

use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\Core\Log;
use App\Models\Core\Widget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Exercises the demo stream exactly as the sh-tailwind skills show it, so a
 * broken example fails CI instead of an app developer's afternoon.
 */
class WidgetsStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_list_widgets(): void
    {
        $token = $this->adminToken();

        $this->stream('admin/widgets', 'create', [], $token, [
            'name' => 'Sprocket',
            'price' => 19.99,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('widget.name', 'Sprocket');

        $this->stream('admin/widgets', 'list', [], $token)
            ->assertOk()
            ->assertJsonPath('data.data.0.name', 'Sprocket');

        $this->assertDatabaseHas('logs', ['slug' => 'widget_created']);
    }

    public function test_row_url_action_deletes_by_posted_id(): void
    {
        $token = $this->adminToken();
        $widget = Widget::query()->create(['name' => 'Old Widget']);

        // ShTable url row-action: no {id} in the URL, id is sent in the body.
        $this->stream('admin/widgets', 'destroy', [], $token, ['id' => $widget->id])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('widgets', ['id' => $widget->id]);
    }

    public function test_scoped_update_uses_initial_params(): void
    {
        $token = $this->adminToken();
        $widget = Widget::query()->create(['name' => 'Draft']);

        $this->postJson('/api/streamline', [
            'stream' => 'admin/widgets',
            'action' => 'update',
            'initialParams' => [$widget->id],
            'params' => [],
            'name' => 'Published',
        ], ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('widget.name', 'Published');

        $this->assertSame(1, Log::query()->where('slug', 'widget_updated')->count());
    }

    public function test_non_admin_cannot_touch_widgets(): void
    {
        $token = User::factory()->create(['role' => 'client'])->createToken('t')->plainTextToken;

        $this->stream('admin/widgets', 'list', [], $token)->assertForbidden();
    }

    private function adminToken(): string
    {
        $department = Department::query()->create(['name' => 'Widget Admins']);

        DepartmentPermission::query()->create([
            'department_id' => $department->id,
            'module' => 'widgets',
            'permissions' => json_encode(['list', 'create', 'update', 'delete'], JSON_THROW_ON_ERROR),
        ]);

        return User::factory()
            ->create(['role' => 'admin', 'department_id' => $department->id])
            ->createToken('test')
            ->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, ?string $token, array $data = [])
    {
        return $this->postJson('/api/streamline', [
            'stream' => $stream,
            'action' => $action,
            'params' => $params,
            ...$data,
        ], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }
}
