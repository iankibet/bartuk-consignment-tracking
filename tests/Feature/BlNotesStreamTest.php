<?php

namespace Tests\Feature;

use App\Models\Bl;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\User;
use App\Services\DailyReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BlNotesStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_read_multiple_notes_and_edit_only_their_own(): void
    {
        $bl = Bl::factory()->create();
        $otherBl = Bl::factory()->create();
        $author = User::factory()->create(['role' => User::ROLE_STAFF]);
        $authorToken = $author->createToken('t')->plainTextToken;
        $colleagueToken = User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;

        $noteId = $this->stream('create', $authorToken, ['bl_id' => $bl->id, 'body' => 'Original note'])->assertOk()->json('note_id');
        $secondId = $this->stream('create', $colleagueToken, ['bl_id' => $bl->id, 'body' => 'A second note'])->assertOk()->json('note_id');
        $this->stream('create', $authorToken, ['bl_id' => $otherBl->id, 'body' => 'Another BL'])->assertOk();
        $this->stream('create', $authorToken, ['bl_id' => $bl->id, 'body' => '  '])
            ->assertUnprocessable()->assertJsonValidationErrors(['body']);

        $edit = ['bl_id' => $bl->id, 'id' => $noteId, 'body' => "Updated note\nSecond line"];
        $this->stream('update', $colleagueToken, $edit)->assertForbidden();
        $this->stream('update', $authorToken, [...$edit, 'bl_id' => $otherBl->id])->assertNotFound();
        $this->stream('update', $authorToken, $edit)->assertOk();

        $entries = $this->stream('list', $colleagueToken, ['bl_id' => $bl->id])
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.data.0.id', $secondId)
            ->assertJsonPath('data.data.1.id', $noteId)
            ->assertJsonPath('data.data.1.author.name', $author->name)
            ->assertJsonPath('data.data.1.body', $edit['body'])
            ->json('data.data');
        $this->assertNotNull($entries[1]['created_at']);
        $this->assertNotNull($entries[1]['edited_at']);
    }

    public function test_clients_can_read_shared_notes_but_cannot_access_internal_notes_or_receive_them_in_reports(): void
    {
        $bl = Bl::factory()->create(['notes' => 'Shared shipment details']);
        $staffToken = User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
        $clientToken = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $bl->client_id])->createToken('t')->plainTextToken;
        $noteId = $this->stream('create', $staffToken, ['bl_id' => $bl->id, 'body' => 'Private handover'])->assertOk()->json('note_id');

        foreach (['list', 'create', 'update', 'destroy'] as $action) {
            $this->stream($action, $clientToken, ['bl_id' => $bl->id, 'id' => $noteId, 'body' => 'Attempt'])->assertForbidden();
        }

        $this->stream('get', $clientToken, ['params' => [$bl->id]], 'ops/bls')
            ->assertOk()
            ->assertJsonPath('bl.notes', 'Shared shipment details')
            ->assertJsonMissingPath('bl.internal_notes')
            ->assertDontSee('Private handover');
        $this->assertStringNotContainsString('Private handover', json_encode(DailyReports::snapshot($bl), JSON_THROW_ON_ERROR));
    }

    public function test_only_authorized_admins_can_remove_notes(): void
    {
        $bl = Bl::factory()->create();
        $staffToken = User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
        $noteId = $this->stream('create', $staffToken, ['bl_id' => $bl->id, 'body' => 'Note to remove'])->assertOk()->json('note_id');
        $data = ['bl_id' => $bl->id, 'id' => $noteId];
        $this->stream('destroy', $staffToken, $data)->assertForbidden();

        $department = Department::query()->create(['name' => 'Note administrators']);
        $adminToken = User::factory()->create(['role' => 'admin', 'department_id' => $department->id])->createToken('t')->plainTextToken;
        $this->stream('destroy', $adminToken, $data)->assertForbidden();

        foreach (['bls' => ['view'], 'bl_notes' => ['list', 'delete']] as $module => $permissions) {
            DepartmentPermission::query()->create([
                'department_id' => $department->id, 'module' => $module, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            ]);
        }
        $this->stream('destroy', $adminToken, $data)->assertOk();
        $this->assertDatabaseMissing('bl_notes', ['id' => $noteId]);
    }

    private function stream(string $action, string $token, array $data, string $stream = 'ops/bl-notes'): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', ['stream' => $stream, 'action' => $action, 'params' => [], ...$data], [
            'Authorization' => 'Bearer '.$token,
        ]);
    }
}
