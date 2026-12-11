<?php

namespace Tests\Feature;

use App\Enums\BlStatus;
use App\Models\Bl;
use App\Models\BlCategory;
use App\Models\Client;
use App\Models\Container;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\ShippingLine;
use App\Models\TransportLocation;
use App\Models\User;
use App\Models\Voyage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS004: BL management.
 */
class BlsStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_a_bl_with_only_the_intake_fields(): void
    {
        $client = Client::factory()->create();
        $category = BlCategory::query()->create(['name' => 'Vehicles']);

        $this->stream('ops/bls', 'create', [], $this->staffToken(), [
            'bl_number' => 'INTAKE123', 'client_id' => $client->id, 'bl_category_id' => $category->id,
            'mode' => 'sea', 'clearance_route' => 'icd',
        ])->assertOk()
            ->assertJsonPath('bl.bl_number', 'INTAKE123')
            ->assertJsonPath('bl.status', 'awaiting_documents')
            ->assertJsonPath('bl.status_label', 'Awaiting documents');

        $this->assertDatabaseHas('bls', [
            'bl_number' => 'INTAKE123', 'client_id' => $client->id, 'bl_category_id' => $category->id,
            'voyage_id' => null, 'cfs_name' => null,
        ]);
    }

    public function test_intake_destination_and_clearance_pickup_are_used_for_dispatch(): void
    {
        $staff = $this->staffToken();
        $client = Client::factory()->create();
        $otherClient = Client::factory()->create();
        $category = BlCategory::query()->create(['name' => 'Vehicles']);
        $port = TransportLocation::query()->create(['name' => 'Mombasa port', 'type' => 'port']);
        $cfs = TransportLocation::query()->create(['name' => 'Coast CFS', 'type' => 'cfs']);
        TransportLocation::query()->create(['name' => 'Second port', 'type' => 'port']);
        $yard = TransportLocation::query()->create(['name' => 'Coast Yard', 'type' => 'yard']);
        $destinationId = $this->stream('admin/transport-locations', 'save', [], $staff, [
            'name' => 'Nakuru', 'type' => 'client_site', 'is_active' => true,
        ])->assertOk()->json('location.id');
        $this->assertDatabaseHas('transport_locations', ['id' => $destinationId, 'client_id' => null]);

        $intake = ['bl_number' => 'ROUTING1', 'client_id' => $client->id, 'bl_category_id' => $category->id, 'mode' => 'sea'];
        $this->stream('ops/bls', 'create', [], $staff, $intake)->assertUnprocessable()->assertJsonValidationErrors('delivery_location_id');
        $this->stream('ops/bls', 'create', [], $staff, [...$intake, 'delivery_location_id' => $yard->id])
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_location_id');
        $blId = $this->stream('ops/bls', 'create', [], $staff, [...$intake, 'delivery_location_id' => $destinationId])
            ->assertOk()->assertJsonPath('bl.clearance_route', null)->assertJsonPath('bl.delivery_location_id', $destinationId)->json('bl.id');

        $otherBlId = $this->stream('ops/bls', 'create', [], $staff, [
            ...$intake, 'bl_number' => 'ROUTING2', 'client_id' => $otherClient->id, 'delivery_location_id' => $destinationId,
        ])->assertOk()->assertJsonPath('bl.delivery_location_id', $destinationId)->json('bl.id');

        $bl = Bl::query()->findOrFail($blId);
        $box = Container::factory()->for($bl)->create(['status' => 'discharged', 'discharged_at' => today(), 'storage_free_days' => 3]);
        $this->assertNull($box->storage_starts_on);
        $this->stream('ops/container-transport', 'details', [$box->id], $staff)
            ->assertOk()->assertJsonPath('blockers.pickup_location', 'Choose the pickup point in BL Clearance.');

        $this->stream('ops/clearance', 'setPickup', [], $staff, ['bl_id' => $blId, 'pickup_location_id' => $yard->id])
            ->assertUnprocessable()->assertJsonValidationErrors('pickup_location_id');
        $clientToken = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $client->id])->createToken('t')->plainTextToken;
        $this->stream('ops/clearance', 'setPickup', [], $clientToken, ['bl_id' => $blId, 'pickup_location_id' => $port->id])->assertForbidden();
        $this->stream('ops/bls', 'get', [$otherBlId], $clientToken)->assertNotFound();
        $this->stream('admin/transport-locations', 'list', [], $clientToken)->assertForbidden();
        $this->stream('ops/clearance', 'setPickup', [], $staff, ['bl_id' => $blId, 'pickup_location_id' => $cfs->id])
            ->assertOk()->assertJsonPath('bl.clearance_route', 'cfs')->assertJsonPath('bl.cfs_name', 'Coast CFS');
        $this->stream('ops/clearance', 'setPickup', [], $staff, ['bl_id' => $blId, 'pickup_location_id' => $port->id])
            ->assertOk()->assertJsonPath('bl.clearance_route', 'direct')->assertJsonPath('bl.cfs_name', null);
        $this->assertNotNull($box->fresh()->storage_starts_on);

        $this->stream('ops/bls', 'get', [$blId], $clientToken)
            ->assertOk()->assertJsonPath('bl.pickup_location.name', 'Mombasa port')->assertJsonPath('bl.delivery_location.name', 'Nakuru');
        $this->stream('ops/container-transport', 'details', [$box->id], $staff)
            ->assertOk()->assertJsonPath('pickup_id', $port->id)->assertJsonCount(1, 'pickups')
            ->assertJsonPath('destination_id', $destinationId)
            ->assertJsonPath('destinations', [['id' => $yard->id, 'name' => 'Coast Yard', 'purposes' => ['yard_transfer']], ['id' => $destinationId, 'name' => 'Nakuru', 'purposes' => ['delivery']]]);
    }

    public function test_voyage_choices_include_the_shipping_line_and_its_free_days(): void
    {
        $line = ShippingLine::query()->create(['name' => 'MSC', 'default_free_days' => 0, 'is_active' => false]);
        $voyage = Voyage::query()->create([
            'shipping_line_id' => $line->id, 'vessel_name' => 'MSC Daniela', 'voyage_number' => 'NX548R', 'eta' => '2026-12-10',
        ]);

        $this->stream('ops/bls', 'formOptions', [], $this->staffToken())
            ->assertOk()
            ->assertJsonPath('shipping_lines', [])
            ->assertJsonPath('voyages.0.id', $voyage->id)
            ->assertJsonPath('voyages.0.name', 'MSC Daniela / NX548R · ETA 10 Dec 2026')
            ->assertJsonPath('voyages.0.shipping_line.id', $line->id)
            ->assertJsonPath('voyages.0.shipping_line.default_free_days', 0);
    }

    public function test_staff_create_a_bl_with_eta_and_ata_from_its_voyage(): void
    {
        $token = $this->staffToken();
        $client = Client::factory()->create();
        $category = BlCategory::query()->create(['name' => 'Vehicles']);
        $line = ShippingLine::query()->create(['name' => 'MSC', 'code' => 'MSC']);

        $voyageId = $this->stream('admin/voyages', 'create', [], $token, [
            'shipping_line_id' => $line->id, 'vessel_name' => 'MSC Daniela', 'voyage_number' => 'NX548R', 'eta' => '2026-12-10',
        ])->assertOk()->json('voyage.id');

        $blId = $this->stream('ops/bls', 'create', [], $token, [
            'bl_number' => 'MEDUKE123456', 'client_id' => $client->id, 'bl_category_id' => $category->id, 'shipping_line_id' => $line->id,
            'voyage_id' => $voyageId, 'mode' => 'sea', 'clearance_route' => 'icd',
            'remarshalling_free_days' => 4, 'storage_free_days' => 4, 'allocated_at' => '2026-12-01',
        ])
            ->assertOk()
            ->assertJsonPath('bl.status', 'awaiting_documents')
            ->assertJsonPath('bl.eta', '2026-12-10')
            ->assertJsonPath('bl.ata', null)
            ->assertJsonPath('bl.allocated_at', '2026-12-01')
            ->json('bl.id');

        // one ATA on the voyage reaches every BL on it
        $this->stream('admin/voyages', 'update', [], $token, [
            'id' => $voyageId, 'vessel_name' => 'MSC Daniela', 'voyage_number' => 'NX548R', 'eta' => '2026-12-10', 'ata' => '2026-12-11',
        ])->assertOk();

        $this->stream('ops/bls', 'get', [$blId], $token)
            ->assertOk()
            ->assertJsonPath('bl.ata', '2026-12-11')
            ->assertJsonPath('bl.voyage.vessel_name', 'MSC Daniela')
            ->assertJsonPath('bl.status_events.0.to_value', 'awaiting_documents');

        // a BL-level ETA overrides the voyage's
        $this->stream('ops/bls', 'update', [], $token, [
            'id' => $blId, 'bl_number' => 'MEDUKE123456', 'client_id' => $client->id, 'voyage_id' => $voyageId,
            'mode' => 'sea', 'clearance_route' => 'icd', 'eta_override' => '2026-12-12',
        ])->assertOk()->assertJsonPath('bl.eta', '2026-12-12');

        $this->stream('ops/bls', 'list', [], $token)
            ->assertOk()
            ->assertJsonPath('data.data.0.bl_number', 'MEDUKE123456')
            ->assertJsonPath('data.data.0.client', $client->name);

        $this->assertDatabaseHas('logs', ['slug' => 'bl_created']);
    }

    public function test_bl_validation_is_field_keyed(): void
    {
        Bl::factory()->create(['bl_number' => 'TAKEN1']);

        $this->stream('ops/bls', 'create', [], $this->staffToken(), [
            'bl_number' => 'TAKEN1', 'mode' => 'ship', 'clearance_route' => 'cfs',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bl_number', 'client_id', 'bl_category_id', 'mode', 'cfs_name']);
    }

    public function test_staff_can_edit_bl_fields_independently(): void
    {
        $token = $this->staffToken();
        $bl = Bl::factory()->create(['clearance_route' => 'cfs', 'cfs_name' => 'Example CFS', 'notes' => 'Original notes']);

        $this->stream('ops/bls', 'update', [], $token, ['id' => $bl->id, 'notes' => 'Updated notes'])
            ->assertOk()
            ->assertJsonPath('bl.notes', 'Updated notes')
            ->assertJsonPath('bl.bl_number', $bl->bl_number)
            ->assertJsonPath('bl.client_id', $bl->client_id)
            ->assertJsonPath('bl.cfs_name', 'Example CFS');

        $this->stream('ops/bls', 'update', [], $token, ['id' => $bl->id, 'cfs_name' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['cfs_name']);
        $this->stream('ops/bls', 'update', [], $token, ['id' => $bl->id, 'clearance_route' => 'direct'])
            ->assertOk()->assertJsonPath('bl.cfs_name', null);
        $this->stream('ops/bls', 'update', [], $token, ['id' => $bl->id, 'clearance_route' => 'cfs'])
            ->assertUnprocessable()->assertJsonValidationErrors(['cfs_name']);
        $this->stream('ops/bls', 'update', [], $token, ['id' => $bl->id, 'clearance_route' => 'cfs', 'cfs_name' => 'New CFS'])
            ->assertOk()->assertJsonPath('bl.cfs_name', 'New CFS');
    }

    public function test_edit_options_require_update_permission(): void
    {
        $department = Department::query()->create(['name' => 'BL editors']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id, 'module' => 'bls',
            'permissions' => json_encode(['update'], JSON_THROW_ON_ERROR),
        ]);
        $editor = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $token = $editor->createToken('t')->plainTextToken;
        $this->stream('ops/bls', 'editOptions', [], $token)->assertOk();
        $this->stream('ops/bls', 'formOptions', [], $token)->assertForbidden();

        $client = User::factory()->create(['role' => User::ROLE_CLIENT])->createToken('t')->plainTextToken;
        $this->stream('ops/bls', 'editOptions', [], $client)->assertForbidden();
    }

    public function test_bl_summary_counts_open_items_only_and_respects_section_permissions(): void
    {
        $bl = Bl::factory()->create();
        Container::factory()->for($bl)->create();
        $bl->issues()->createMany([
            ['title' => 'Inspection hold', 'kind' => 'hold', 'status' => 'open', 'raised_at' => now()],
            ['title' => 'Resolved hold', 'kind' => 'hold', 'status' => 'resolved', 'raised_at' => now()],
            ['title' => 'Open query', 'kind' => 'query', 'status' => 'open', 'raised_at' => now()],
        ]);
        $bl->documentRequests()->createMany([
            ['type_name' => 'Packing list', 'status' => 'open'],
            ['type_name' => 'Invoice', 'status' => 'fulfilled'],
        ]);

        $this->stream('ops/bls', 'get', [$bl->id], $this->staffToken())
            ->assertOk()
            ->assertJsonPath('bl.containers_count', 1)
            ->assertJsonPath('bl.open_holds_count', 1)
            ->assertJsonPath('bl.open_document_requests_count', 1);

        $department = Department::query()->create(['name' => 'BL viewers']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id, 'module' => 'bls',
            'permissions' => json_encode(['view'], JSON_THROW_ON_ERROR),
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);

        $this->stream('ops/bls', 'get', [$bl->id], $admin->createToken('t')->plainTextToken)
            ->assertOk()
            ->assertJsonMissingPath('bl.containers_count')
            ->assertJsonMissingPath('bl.open_holds_count')
            ->assertJsonMissingPath('bl.open_document_requests_count');
    }

    public function test_status_moves_through_the_lifecycle_with_history(): void
    {
        $token = $this->staffToken();
        $bl = Bl::factory()->create();

        $this->stream('ops/bls', 'changeStatus', [], $token, [
            'id' => $bl->id, 'status' => 'docs_received', 'occurred_at' => '2026-12-01 09:00',
        ])->assertOk()->assertJsonPath('bl.status_label', 'Documents received');

        $this->stream('ops/bls', 'changeStatus', [], $token, [
            'id' => $bl->id, 'status' => 'entry_lodged', 'occurred_at' => '2026-12-01 09:30', 'remarks' => 'Entry C123 lodged',
        ])->assertOk()->assertJsonPath('bl.status', 'entry_lodged')->assertJsonPath('bl.status_label', 'IDF / entry lodged');

        // same status again is refused; unknown and future dates are refused
        $this->stream('ops/bls', 'changeStatus', [], $token, ['id' => $bl->id, 'status' => 'entry_lodged'])->assertStatus(422);
        $this->stream('ops/bls', 'changeStatus', [], $token, ['id' => $bl->id, 'status' => 'teleported'])->assertUnprocessable();
        $this->stream('ops/bls', 'changeStatus', [], $token, ['id' => $bl->id, 'status' => 'arrived', 'occurred_at' => now()->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['occurred_at']);

        $this->stream('ops/bls', 'changeStatus', [], $token, ['id' => $bl->id, 'status' => 'closed'])
            ->assertOk()->assertJsonPath('bl.closed_at', now()->toDateString());
        // reopening (a correction) clears closed_at
        $this->stream('ops/bls', 'changeStatus', [], $token, ['id' => $bl->id, 'status' => 'cleared', 'remarks' => 'Closed by mistake'])
            ->assertOk()->assertJsonPath('bl.closed_at', null);

        $events = $bl->statusEvents()->get();
        $this->assertSame(['cleared', 'closed', 'entry_lodged', 'docs_received'], $events->pluck('to_value')->all());
        $entry = $events->firstWhere('to_value', 'entry_lodged');
        $this->assertSame('Entry C123 lodged', $entry->remarks);
        $this->assertSame('2026-12-01 09:30:00', $entry->occurred_at->format('Y-m-d H:i:s'));
    }

    public function test_client_logins_only_see_their_own_bls_and_cannot_change_them(): void
    {
        $mine = Bl::factory()->create(['bl_number' => 'MINE1']);
        $theirs = Bl::factory()->create(['bl_number' => 'THEIRS1']);
        $login = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $mine->client_id]);
        $token = $login->createToken('t')->plainTextToken;

        $rows = $this->stream('ops/bls', 'list', [], $token)->assertOk()->json('data.data');
        $this->assertSame(['MINE1'], array_column($rows, 'bl_number'));

        $this->stream('ops/bls', 'get', [$mine->id], $token)->assertOk()->assertJsonPath('bl.bl_number', 'MINE1');
        $this->stream('ops/bls', 'get', [$theirs->id], $token)->assertNotFound();

        $this->stream('ops/bls', 'changeStatus', [], $token, ['id' => $mine->id, 'status' => 'closed'])->assertForbidden();
        $this->stream('ops/bls', 'update', [], $token, ['id' => $mine->id, 'bl_number' => 'X'])->assertForbidden();
        $this->stream('ops/bls', 'create', [], $token, ['bl_number' => 'NEW1'])->assertForbidden();
        $this->stream('admin/voyages', 'list', [], $token)->assertForbidden();

        // a client login without a client sees nothing
        $orphan = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => null])->createToken('t')->plainTextToken;
        $this->assertSame([], $this->stream('ops/bls', 'list', [], $orphan)->json('data.data'));
    }

    public function test_list_filters_by_open_status_and_client(): void
    {
        $token = $this->staffToken();
        $open = Bl::factory()->create(['bl_number' => 'OPEN1']);
        $closed = Bl::factory()->create(['bl_number' => 'CLOSED1']);
        $closed->changeStatus(BlStatus::Closed, now());

        $rows = $this->stream('ops/bls', 'list', [], $token, ['status' => 'open'])->json('data.data');
        $this->assertSame(['OPEN1'], array_column($rows, 'bl_number'));

        $rows = $this->stream('ops/bls', 'list', [], $token, ['client_id' => $closed->client_id])->json('data.data');
        $this->assertSame(['CLOSED1'], array_column($rows, 'bl_number'));
    }

    public function test_only_admins_delete_bls(): void
    {
        $bl = Bl::factory()->create();

        $this->stream('ops/bls', 'destroy', [], $this->staffToken(), ['id' => $bl->id])->assertForbidden();

        $department = Department::query()->create(['name' => 'Ops admins']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id, 'module' => 'bls',
            'permissions' => json_encode(['list', 'delete'], JSON_THROW_ON_ERROR),
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);

        $this->stream('ops/bls', 'destroy', [], $admin->createToken('t')->plainTextToken, ['id' => $bl->id])->assertOk();
        $this->assertDatabaseMissing('bls', ['id' => $bl->id]);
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
