<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Models\Bl;
use App\Models\Container;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\ContainerNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS005: containers per BL.
 */
class ContainersStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_container_numbers_are_checked_against_iso_6346(): void
    {
        $this->assertTrue(ContainerNumber::isValid('CSQU3054383'));
        $this->assertFalse(ContainerNumber::isValid('CSQU3054384'));   // wrong check digit
        $this->assertFalse(ContainerNumber::isValid('CSQ3054383'));    // too short
        $this->assertSame('CSQU3054383', ContainerNumber::normalize(' csqu 305438-3 '));
    }

    public function test_staff_bulk_add_containers_by_pasting_lines(): void
    {
        $bl = Bl::factory()->create();
        $token = $this->staffToken();

        $this->stream('ops/containers', 'options', [$bl->id], $token)->assertOk()
            ->assertJsonPath('sizes.0', '40FT')->assertJsonPath('sizes.1', '20FT')->assertJsonPath('sizes.2', 'Special');
        $this->stream('ops/containers', 'bulkAdd', [], $token, [
            'bl_id' => $bl->id,
            'size_type' => '40FT',
            'containers' => "CSQU3054383\nmsku9070323, 20GP, SEAL778\n\n  MSCU1234567 special\t",
        ])->assertOk()->assertJsonPath('added', 3);

        $containers = $bl->containers()->orderBy('container_number')->get();
        $this->assertSame(['CSQU3054383', 'MSCU1234567', 'MSKU9070323'], $containers->pluck('container_number')->all());
        $this->assertSame(['40FT', 'Special', '20GP'], $containers->pluck('size_type')->all());
        $this->assertSame('SEAL778', $containers[2]->seal_number);
        $this->assertSame(ContainerStatus::OnVessel, $containers[0]->status);
        $this->assertSame(3, StatusEvent::query()->where('subject_type', (new Container)->getMorphClass())->count());

        $this->stream('ops/containers', 'list', [$bl->id], $token)
            ->assertOk()
            ->assertJsonCount(3, 'data.data')
            ->assertJsonPath('data.data.0.location', 'On vessel');
    }

    public function test_bulk_add_rejects_the_whole_batch_and_lists_every_bad_line(): void
    {
        $bl = Bl::factory()->create();
        Container::factory()->for($bl)->create(['container_number' => 'CSQU3054383']);

        $errors = $this->stream('ops/containers', 'bulkAdd', [], $this->staffToken(), [
            'bl_id' => $bl->id,
            'containers' => "MSKU9070323\nCSQU3054383\nHELLO\nMSKU9070323",
        ])->assertUnprocessable()->json('errors.containers');

        $this->assertCount(3, $errors);
        $this->assertStringContainsString('Line 2: CSQU3054383 is already on this BL', $errors[0]);
        $this->assertStringContainsString('Line 3: HELLO is not a container number', $errors[1]);
        $this->assertStringContainsString('Line 4: MSKU9070323 is already on this BL', $errors[2]);
        $this->assertSame(1, $bl->containers()->count());
    }

    public function test_bulk_status_change_sets_the_dates_and_logs_who_and_when(): void
    {
        $bl = Bl::factory()->create(['clearance_route' => 'icd']);
        [$a, $b] = Container::factory()->for($bl)->count(2)->create();
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $token = $staff->createToken('t')->plainTextToken;

        $this->stream('ops/containers', 'changeStatus', [], $token, [
            'ids' => [$a->id, $b->id], 'status' => 'discharged', 'occurred_at' => '2026-11-26 14:00', 'remarks' => 'Discharged off MSC Daniela',
        ])->assertOk()->assertJsonPath('updated', 2);

        $this->stream('ops/containers', 'changeStatus', [], $token, [
            'id' => $a->id, 'status' => 'at_icd', 'occurred_at' => '2026-11-28',
        ])->assertOk();

        $a->refresh();
        $this->assertSame(ContainerStatus::AtIcd, $a->status);
        $this->assertSame('2026-11-26', $a->discharged_at->format('Y-m-d'));
        $this->assertSame('2026-11-28', $a->arrived_icd_at->format('Y-m-d'));
        $this->assertSame('2026-11-26', $b->fresh()->discharged_at->format('Y-m-d'));

        $event = $a->statusEvents()->where('to_value', 'discharged')->firstOrFail();
        $this->assertSame($staff->id, $event->recorded_by);
        $this->assertSame('2026-11-26 14:00', $event->occurred_at->format('Y-m-d H:i'));
        $this->assertSame('Discharged off MSC Daniela', $event->remarks);

        $this->stream('ops/containers', 'get', [$a->id], $token)
            ->assertOk()
            ->assertJsonPath('container.location', 'ICD')
            ->assertJsonPath('container.status_events.0.to_value', 'at_icd')
            ->assertJsonPath('container.status_events.0.recorder.name', $staff->name);
    }

    public function test_a_status_must_fit_the_container_route(): void
    {
        $bl = Bl::factory()->create(['clearance_route' => 'direct']);
        $direct = Container::factory()->for($bl)->create();
        $viaIcd = Container::factory()->for($bl)->create(['clearance_route' => 'icd']);

        $this->stream('ops/containers', 'changeStatus', [], $this->staffToken(), [
            'ids' => [$direct->id, $viaIcd->id], 'status' => 'railed_to_icd',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->assertSame(ContainerStatus::OnVessel, $viaIcd->fresh()->status);

        $this->stream('ops/containers', 'changeStatus', [], $this->staffToken(), [
            'ids' => [$viaIcd->id], 'status' => 'railed_to_icd',
        ])->assertOk();
    }

    public function test_editing_dates_is_logged_and_numbers_are_validated(): void
    {
        $container = Container::factory()->create(['container_number' => 'CSQU3054383', 'discharged_at' => '2026-11-25']);
        Container::factory()->for($container->bl)->create(['container_number' => 'MSKU9070323']);
        $token = $this->staffToken();

        $this->stream('ops/containers', 'update', [], $token, ['id' => $container->id, 'container_number' => 'HELLO'])
            ->assertUnprocessable()->assertJsonValidationErrors(['container_number']);
        $this->stream('ops/containers', 'update', [], $token, ['id' => $container->id, 'container_number' => 'MSKU9070323'])
            ->assertUnprocessable()->assertJsonValidationErrors(['container_number']);

        $this->stream('ops/containers', 'update', [], $token, [
            'id' => $container->id, 'container_number' => 'mscu1234567', 'discharged_at' => '2026-11-26', 'seal_number' => 'S1',
        ])->assertOk()
            ->assertJsonPath('container.container_number', 'MSCU1234567')
            ->assertJsonPath('container.discharged_at', '2026-11-26');

        $event = $container->statusEvents()->where('field', 'discharged_at')->firstOrFail();
        $this->assertSame(['2026-11-25', '2026-11-26'], [$event->from_value, $event->to_value]);
    }

    public function test_clients_see_their_own_containers_read_only(): void
    {
        $mine = Container::factory()->create();
        $theirs = Container::factory()->create();
        $token = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $mine->bl->client_id])->createToken('t')->plainTextToken;

        $this->stream('ops/containers', 'list', [$mine->bl_id], $token)->assertOk()->assertJsonCount(1, 'data.data');
        $this->stream('ops/containers', 'list', [$theirs->bl_id], $token)->assertOk()->assertJsonCount(0, 'data.data');
        $this->stream('ops/containers', 'get', [$mine->id], $token)
            ->assertOk()->assertJsonPath('available_statuses', [])->assertJsonPath('container.bl.bl_number', $mine->bl->bl_number);
        $this->stream('ops/containers', 'get', [$theirs->id], $token)->assertNotFound();
        $this->stream('ops/containers', 'options', [$theirs->bl_id], $token)->assertNotFound();

        $this->stream('ops/containers', 'changeStatus', [], $token, ['ids' => [$mine->id], 'status' => 'discharged'])->assertForbidden();
        $this->stream('ops/containers', 'bulkAdd', [], $token, ['bl_id' => $mine->bl_id, 'containers' => 'CSQU3054383'])->assertForbidden();
    }

    public function test_overview_searches_across_bls_and_scopes_filter_options_to_the_client(): void
    {
        $first = Bl::factory()->create(['clearance_route' => 'direct']);
        $second = Bl::factory()->create(['clearance_route' => 'cfs', 'cfs_name' => 'Coast freight station']);
        $direct = Container::factory()->for($first)->create(['container_number' => 'CSQU3054383']);
        $cfs = Container::factory()->for($second)->create();
        $direct->changeStatus(ContainerStatus::Discharged, now()->subDay());
        $cfs->changeStatus(ContainerStatus::ReadyToLoad, now());
        $staff = $this->staffToken();

        $this->stream('ops/containers', 'overview', [], $staff, ['order_by' => 'last_update_at', 'order_method' => 'desc'])
            ->assertOk()->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.id', $cfs->id)
            ->assertJsonPath('data.data.0.current_location', 'Coast freight station')
            ->assertJsonPath('data.data.0.tracking_status', 'ready_to_load');
        $this->stream('ops/containers', 'overview', [], $staff, ['filter_value' => $first->bl_number, 'tracking_status' => 'discharged', 'current_location' => 'Mombasa port'])
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $direct->id);
        $this->stream('ops/containers', 'overviewFilters', [], $staff)
            ->assertOk()->assertJsonPath('locations', ['Coast freight station', 'Mombasa port']);

        $client = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $first->client_id])->createToken('t')->plainTextToken;
        $this->stream('ops/containers', 'overview', [], $client)
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $direct->id);
        $this->stream('ops/containers', 'overviewFilters', [], $client)->assertOk()->assertJsonPath('locations', ['Mombasa port']);
    }

    public function test_deleting_a_bl_clears_its_containers_and_their_history(): void
    {
        $container = Container::factory()->create();
        $container->changeStatus(ContainerStatus::Discharged, now());
        $department = Department::query()->create(['name' => 'Ops']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id, 'module' => 'bls', 'permissions' => json_encode(['delete']),
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);

        $this->stream('ops/bls', 'destroy', [], $admin->createToken('t')->plainTextToken, ['id' => $container->bl_id])->assertOk();

        $this->assertDatabaseCount('containers', 0);
        $this->assertDatabaseCount('status_events', 0);
    }

    private function staffToken(): string
    {
        return User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, ?string $token, array $data = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => $stream, 'action' => $action, 'params' => $params, ...$data,
        ], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }
}
