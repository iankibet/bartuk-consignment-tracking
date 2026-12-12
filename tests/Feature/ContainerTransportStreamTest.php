<?php

namespace Tests\Feature;

use App\Models\Bl;
use App\Models\Container;
use App\Models\Document;
use App\Models\User;
use App\Services\DailyReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ContainerTransportStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_track_a_container_through_a_yard_to_delivery_and_empty_return(): void
    {
        $this->freezeTime();
        $staff = $this->token();
        $bl = Bl::factory()->create(['clearance_route' => 'direct', 'released_at' => today(), 'kpa_charges_status' => 'paid']);
        $container = Container::factory()->for($bl)->create(['status' => 'discharged', 'discharged_at' => today()]);
        $truck = $this->stream('admin/trucks', 'save', ['registration' => 'kcz 123-a', 'transporter' => 'Coast Haulage', 'is_active' => 1], $staff)
            ->assertOk()->assertJsonPath('truck.registration', 'KCZ123A')->json('truck.id');
        $this->stream('admin/trucks', 'save', ['registration' => 'KCZ123A', 'transporter' => 'Duplicate', 'is_active' => 1], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('registration');
        $port = $this->location($staff, 'Mombasa port', 'port');
        $yard = $this->location($staff, 'Coast yard', 'yard');
        $site = $this->location($staff, 'Factory', 'client_site');
        $depot = $this->location($staff, 'Empty depot', 'return_depot');

        $this->stream('ops/container-transport', 'details', ['container_id' => $container->id], $staff)
            ->assertOk()->assertJsonPath('pickup_id', $port)->assertJsonCount(2, 'destinations');

        $assignment = ['container_id' => $container->id, 'truck_id' => $truck, 'origin_id' => $port, 'destination_id' => $yard,
            'eta_at' => now()->addHour()->format('Y-m-d H:i:s'), 'driver' => 'Driver One', 'dispatch_note' => 'Internal note'];
        $client = $this->token(User::ROLE_CLIENT, $bl->client_id);

        $this->transport('assign', [...$assignment, 'destination_id' => $depot], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('destination_id');
        $this->transport('assign', $assignment, $client)->assertForbidden();
        $this->stream('ops/containers', 'changeStatus', ['id' => $container->id, 'status' => 'loaded'], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertNull($container->fresh()->loaded_at);
        $first = $this->transport('assign', $assignment, $staff)->assertOk()->json('id');
        $this->transport('assign', $assignment, $staff)->assertUnprocessable()->assertJsonValidationErrors('container_id');
        $this->transport('arrive', ['id' => $first], $staff)->assertUnprocessable()->assertJsonValidationErrors('occurred_at');
        $this->transport('dispatch', ['state' => 'assigned', 'order_by' => 'eta_at', 'order_method' => 'asc'], $staff)
            ->assertOk()->assertJsonCount(1, 'data.data');

        $this->stream('ops/containers', 'list', ['params' => [$bl->id]], $client)
            ->assertOk()->assertJsonPath('data.data.0.transport.state', 'assigned')
            ->assertJsonMissing(['driver' => 'Driver One'])->assertJsonMissing(['dispatch_note' => 'Internal note']);
        $this->transport('details', ['container_id' => $container->id], $client)->assertForbidden();

        $this->transport('depart', ['id' => $first], $staff)->assertUnprocessable()->assertJsonValidationErrors('occurred_at');
        $this->transport('load', ['id' => $first], $staff)->assertOk();
        $this->transport('cancel', ['id' => $first], $staff)->assertUnprocessable();
        $this->stream('ops/containers', 'get', ['params' => [$container->id]], $client)
            ->assertOk()->assertJsonPath('container.status', 'loaded')->assertJsonPath('container.location', 'Mombasa port')
            ->assertJsonPath('container.transport.state', 'assigned')->assertJsonPath('container.transport.loaded_at', now()->toIso8601String());
        $bl->issues()->create(['kind' => 'hold', 'title' => 'Gate hold', 'raised_at' => now()]);
        $this->transport('details', ['container_id' => $container->id], $staff)
            ->assertOk()->assertJsonPath('blockers.hold', 'There is an open hold. Resolve it once the hold has been lifted.');
        $this->transport('depart', ['id' => $first], $staff)->assertUnprocessable()->assertJsonValidationErrors('occurred_at');
        $bl->issues()->firstOrFail()->update(['status' => 'resolved']);
        $this->transport('depart', ['id' => $first], $staff)->assertOk();
        $this->stream('ops/containers', 'overview', ['tracking_status' => 'in_transit', 'current_location' => 'On the road'], $staff)
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.location', 'On the road to Coast yard');
        $this->stream('ops/containers', 'overview', ['current_location' => 'Coast yard'], $staff)
            ->assertOk()->assertJsonCount(0, 'data.data');
        $this->transport('dispatch', ['state' => 'in_transit'], $staff)->assertOk()->assertJsonCount(1, 'data.data');
        $snapshot = DailyReports::snapshot($bl);
        $this->assertSame('On the road to Coast yard', $snapshot['containers'][0]['location']);
        $this->assertSame('in_transit', $snapshot['containers'][0]['transport']['state']);
        $this->transport('arrive', ['id' => $first, 'occurred_at' => now()->subMinute()->toDateTimeString()], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('occurred_at');
        $this->transport('arrive', ['id' => $first], $staff)->assertOk();
        $this->assertSame('loaded', $container->fresh()->status->value);
        $this->stream('ops/containers', 'get', ['params' => [$container->id]], $staff)
            ->assertOk()->assertJsonPath('available_statuses', [])->assertJsonPath('container.status_label', 'At storage yard');
        $this->transport('storage', ['yard_id' => $yard], $staff)
            ->assertOk()->assertJsonPath('data.data.0.destination_name', 'Coast yard')->assertJsonPath('data.data.0.onward_assigned', false);

        $this->transport('assign', [...$assignment, 'destination_id' => $site], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('origin_id');
        $second = $this->transport('assign', [...$assignment, 'origin_id' => $yard, 'destination_id' => $site], $staff)->assertOk()->json('id');
        $this->transport('storage', ['yard_id' => $yard], $staff)->assertOk()->assertJsonPath('data.data.0.onward_assigned', true);
        $this->stream('ops/containers', 'overview', ['tracking_status' => 'at_yard', 'current_location' => 'Coast yard'], $staff)
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.transport.destination', 'Factory');
        $this->transport('load', ['id' => $second], $staff)->assertOk();
        $this->transport('storage', ['yard_id' => $yard], $staff)->assertOk()->assertJsonCount(1, 'data.data');
        $this->transport('depart', ['id' => $second], $staff)->assertOk();
        $this->transport('storage', ['yard_id' => $yard], $staff)->assertOk()->assertJsonCount(0, 'data.data');
        $this->transport('arrive', ['id' => $second], $staff)->assertOk();
        $this->assertSame('delivered', $container->fresh()->status->value);
        $this->assertSame(today()->toDateString(), $container->fresh()->delivered_at->toDateString());

        $this->transport('details', ['container_id' => $container->id], $staff)
            ->assertOk()->assertJsonPath('returning_empty', true)->assertJsonPath('open_id', null)
            ->assertJsonPath('movements.0.state', 'arrived');

        $third = $this->transport('assign', [...$assignment, 'origin_id' => $site, 'destination_id' => $depot], $staff)->assertOk()->json('id');
        $this->transport('load', ['id' => $third], $staff)->assertOk();
        $this->transport('depart', ['id' => $third], $staff)->assertOk();
        $this->stream('ops/containers', 'overview', ['tracking_status' => 'empty_return_in_transit'], $staff)
            ->assertOk()->assertJsonPath('data.data.0.status_label', 'Empty return in transit');
        config(['filesystems.documents_disk' => 'test-documents']);
        Storage::fake('test-documents');
        $this->uploadInterchange('arrive', ['id' => $third, 'confirm' => '1'], $staff)->assertOk();
        $this->assertSame('empty_returned', $container->fresh()->status->value);
        $this->stream('ops/containers', 'get', ['params' => [$container->id]], $staff)
            ->assertOk()->assertJsonPath('available_statuses.0.value', 'closed')->assertJsonCount(1, 'available_statuses');
        $this->assertSame('eir.pdf', $container->interchangeFiles()->sole()->original_name);
        $this->assertSame(9, $container->statusEvents()->where('field', 'transport')->count());
    }

    public function test_ready_assignment_can_be_confirmed_without_departure_and_return_proof_can_follow(): void
    {
        $this->freezeTime();
        config(['filesystems.documents_disk' => 'test-documents']);
        Storage::fake('test-documents');
        $staff = $this->token();
        $bl = Bl::factory()->create(['clearance_route' => 'direct', 'released_at' => today(), 'kpa_charges_status' => 'paid']);
        $container = Container::factory()->for($bl)->create(['status' => 'discharged', 'discharged_at' => today()]);
        $port = $this->location($staff, 'Port', 'port');
        $yard = $this->location($staff, 'Yard', 'yard');
        $factory = $this->location($staff, 'Factory', 'client_site');
        $depot = $this->location($staff, 'Depot', 'return_depot');
        $truck = $this->stream('admin/trucks', 'save', ['registration' => 'KDC333A', 'transporter' => 'Fleet', 'is_active' => true], $staff)
            ->assertOk()->json('truck.id');
        $assignment = ['container_id' => $container->id, 'truck_id' => $truck, 'ready' => true];

        $transfer = $this->transport('assign', [...$assignment, 'origin_id' => $port, 'destination_id' => $yard], $staff)->assertOk()->json('id');
        $this->assertSame('loaded', $container->fresh()->status->value);
        $hold = $bl->issues()->create(['kind' => 'hold', 'title' => 'Hold reported after loading', 'raised_at' => now()]);
        $this->transport('depart', ['id' => $transfer], $staff)->assertUnprocessable()->assertJsonValidationErrors('occurred_at');
        $this->transport('arrive', ['id' => $transfer, 'confirm' => '1'], $staff)->assertOk();
        $hold->update(['status' => 'resolved']);
        $this->assertNull($container->movements()->findOrFail($transfer)->departed_at);
        $this->stream('ops/containers', 'overview', ['tracking_status' => 'at_yard', 'current_location' => 'Yard'], $staff)
            ->assertOk()->assertJsonCount(1, 'data.data');

        $delivery = $this->transport('assign', [...$assignment, 'origin_id' => $yard, 'destination_id' => $factory, 'departed_at' => now()->toDateTimeString()], $staff)
            ->assertOk()->json('id');
        $this->transport('dispatch', ['state' => 'in_transit'], $staff)->assertOk()->assertJsonCount(1, 'data.data');
        $this->transport('storage', ['yard_id' => $yard], $staff)->assertOk()->assertJsonCount(0, 'data.data');
        $this->transport('arrive', ['id' => $delivery, 'confirm' => '1'], $staff)->assertOk();
        $this->transport('details', ['container_id' => $container->id], $staff)->assertOk()
            ->assertJsonPath('return_truck_id', $truck)->assertJsonPath('pickup_id', $factory)->assertJsonPath('destination_id', null);

        $return = $this->transport('assign', [...$assignment, 'origin_id' => $factory, 'destination_id' => $depot], $staff)->assertOk()->json('id');
        $this->transport('arrive', ['id' => $return, 'confirm' => '1'], $staff)->assertOk();
        $this->transport('details', ['container_id' => $container->id], $staff)->assertOk()
            ->assertJsonPath('empty_returned', true)->assertJsonPath('interchange_file', null);
        $close = ['id' => $container->id, 'status' => 'closed'];
        $this->stream('ops/containers', 'changeStatus', $close, $staff)->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->transport('uploadInterchange', ['container_id' => $container->id], $staff)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->uploadInterchange('uploadInterchange', ['container_id' => $container->id], $staff)->assertOk();
        $file = $bl->documents()->sole();
        $this->assertSame($container->id, $file->container_id);
        $this->assertSame(Document::CONTAINER_INTERCHANGE, $file->type_name);
        Storage::disk($file->disk)->assertExists($file->path);
        $this->transport('details', ['container_id' => $container->id], $staff)->assertOk()
            ->assertJsonPath('interchange_file.original_name', 'eir.pdf');
        $this->stream('ops/containers', 'changeStatus', $close, $staff)->assertOk();
    }

    public function test_assignments_can_be_cancelled_and_inactive_trucks_cannot_be_assigned(): void
    {
        $staff = $this->token();
        $bl = Bl::factory()->create(['clearance_route' => 'icd', 'released_at' => today(), 'kpa_charges_status' => 'paid']);
        $container = Container::factory()->for($bl)->create(['status' => 'at_icd']);
        $origin = $this->location($staff, 'ICD', 'icd');
        $yard = $this->location($staff, 'Main yard', 'yard');
        $truck = $this->stream('admin/trucks', 'save', ['registration' => 'KAZ222A', 'transporter' => 'Fleet', 'is_active' => 1], $staff)
            ->assertOk()->json('truck.id');
        $assignment = ['container_id' => $container->id, 'truck_id' => $truck, 'origin_id' => $origin, 'destination_id' => $yard];
        $first = $this->transport('assign', $assignment, $staff)->assertOk()->json('id');

        $this->transport('update', [...$assignment, 'id' => $first, 'driver' => 'New driver'], $staff)->assertOk();
        $this->transport('cancel', ['id' => $first], $staff)->assertOk();
        $this->transport('depart', ['id' => $first], $staff)->assertUnprocessable();

        $this->stream('admin/trucks', 'save', ['id' => $truck, 'registration' => 'KAZ222A', 'transporter' => 'Fleet', 'is_active' => 0], $staff)->assertOk();
        $this->transport('assign', $assignment, $staff)->assertUnprocessable()->assertJsonValidationErrors('truck_id');

        $this->transport('details', ['container_id' => $container->id], $staff)
            ->assertOk()->assertJsonCount(0, 'trucks')->assertJsonPath('movements.0.truck.registration', 'KAZ222A')
            ->assertJsonPath('movements.0.state', 'cancelled');
    }

    public function test_legacy_loaded_container_can_add_transport_details_and_confirm_loading(): void
    {
        $staff = $this->token();
        $bl = Bl::factory()->create(['clearance_route' => 'direct']);
        $container = Container::factory()->for($bl)->create(['status' => 'loaded', 'discharged_at' => today()]);
        $this->transport('details', ['container_id' => $container->id], $staff)->assertOk()
            ->assertJsonPath('bl_id', $bl->id)
            ->assertJsonPath('blockers.release', 'Record all required authority releases.')
            ->assertJsonPath('blockers.kpa', 'No KPA charge is recorded. Add the charge and record its payment once confirmed.')
            ->assertJsonPath('pickup_type', 'Port')
            ->assertJsonCount(0, 'pickups')->assertJsonCount(0, 'destinations');

        $port = $this->location($staff, 'Mombasa port', 'port');
        $yard = $this->location($staff, 'Coast yard', 'yard');
        $truck = $this->stream('admin/trucks', 'save', ['registration' => 'KDF123A', 'transporter' => 'Fleet', 'is_active' => 1], $staff)
            ->assertOk()->json('truck.id');
        $assignment = ['container_id' => $container->id, 'truck_id' => $truck, 'origin_id' => $port, 'destination_id' => $yard];

        $this->transport('assign', $assignment, $staff)->assertUnprocessable()->assertJsonValidationErrors('container_id');
        $bl->authorityReleases()->create(['authority' => 'kra_customs', 'released_at' => today()]);
        $bl->charges()->create(['authority' => 'kpa', 'description' => 'Port charges', 'amount' => 100, 'currency' => 'USD', 'status' => 'paid']);
        $bl->refreshClearance();
        $movement = $this->transport('assign', $assignment, $staff)->assertOk()->json('id');
        $this->transport('load', ['id' => $movement], $staff)->assertOk();
        $this->assertSame(today()->toDateString(), $container->fresh()->loaded_at->toDateString());
    }

    public function test_multi_role_site_uses_trip_purpose_and_requires_an_empty_return_trip(): void
    {
        $this->freezeTime();
        $staff = $this->token();
        $port = $this->location($staff, 'Port', 'port');
        $roles = ['icd', 'cfs', 'yard', 'client_site', 'return_depot'];
        $site = $this->stream('admin/transport-locations', 'save', ['name' => 'Inland terminal', 'roles' => $roles, 'is_active' => true], $staff)
            ->assertOk()->assertJsonPath('location.roles', $roles)->json('location.id');
        $truck = $this->stream('admin/trucks', 'save', ['registration' => 'KDA100A', 'transporter' => 'Fleet', 'is_active' => true], $staff)
            ->assertOk()->json('truck.id');

        $pickupBl = Bl::factory()->create();
        $this->stream('ops/clearance', 'setPickup', ['bl_id' => $pickupBl->id, 'pickup_location_id' => $site], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('pickup_location_id');
        $this->stream('ops/clearance', 'setPickup', ['bl_id' => $pickupBl->id, 'pickup_location_id' => $site, 'pickup_role' => 'icd'], $staff)
            ->assertOk()->assertJsonPath('bl.clearance_route', 'icd');

        $bl = Bl::factory()->create(['clearance_route' => 'direct', 'released_at' => today(), 'kpa_charges_status' => 'paid']);
        [$delivery, $storage] = Container::factory()->for($bl)->count(2)->create(['status' => 'discharged', 'discharged_at' => today()]);

        $assignment = ['truck_id' => $truck, 'origin_id' => $port, 'destination_id' => $site];
        $this->transport('assign', [...$assignment, 'container_id' => $delivery->id], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('purpose');
        foreach (['delivery' => $delivery, 'yard_transfer' => $storage] as $purpose => $box) {
            $id = $this->transport('assign', [...$assignment, 'container_id' => $box->id, 'purpose' => $purpose], $staff)->assertOk()->json('id');
            $this->transport('load', ['id' => $id], $staff)->assertOk();
            $this->transport('depart', ['id' => $id], $staff)->assertOk();
            $this->transport('arrive', ['id' => $id], $staff)->assertOk();
        }

        $this->assertSame('delivered', $delivery->fresh()->status->value);
        $this->assertSame('loaded', $storage->fresh()->status->value);
        $this->transport('storage', ['yard_id' => $site], $staff)->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.container_id', $storage->id);
        $this->transport('details', ['container_id' => $delivery->id], $staff)->assertOk()
            ->assertJsonPath('returning_empty', true)->assertJsonCount(0, 'destinations');

        $return = ['container_id' => $delivery->id, 'truck_id' => $truck, 'origin_id' => $site, 'purpose' => 'empty_return', 'ready' => true];
        $this->transport('assign', [...$return, 'destination_id' => $site], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('destination_id');
        $this->transport('handover', ['container_id' => $delivery->id], $staff)->assertNotFound();
        $this->stream('ops/containers', 'changeStatus', ['id' => $delivery->id, 'status' => 'empty_returned'], $staff)
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->stream('ops/containers', 'update', [
            'id' => $delivery->id, 'container_number' => $delivery->container_number, 'empty_returned_at' => today()->toDateString(),
        ], $staff)->assertUnprocessable()->assertJsonValidationErrors('empty_returned_at');
        $this->assertSame('delivered', $delivery->fresh()->status->value);

        $depot = $this->location($staff, 'Empty depot', 'return_depot');
        $id = $this->transport('assign', [...$return, 'destination_id' => $depot], $staff)->assertOk()->json('id');
        $this->transport('arrive', ['id' => $id, 'confirm' => '1'], $staff)->assertOk();
        $this->assertSame('empty_returned', $delivery->fresh()->status->value);
        $this->stream('ops/containers', 'get', ['params' => [$delivery->id]], $staff)
            ->assertOk()->assertJsonPath('container.location', 'Empty depot');
    }

    public function test_previously_recorded_handovers_remain_visible(): void
    {
        $container = Container::factory()->create(['status' => 'empty_returned', 'empty_returned_at' => today()]);
        $container->statusEvents()->create([
            'field' => 'transport', 'from_value' => 'empty_handover',
            'to_value' => 'Empty handed over at Inland terminal', 'occurred_at' => now(),
        ]);

        $this->transport('details', ['container_id' => $container->id], $this->token())->assertOk()
            ->assertJsonPath('empty_handover.to_value', 'Empty handed over at Inland terminal');
    }

    private function token(string $role = User::ROLE_STAFF, ?int $clientId = null): string
    {
        return User::factory()->create(['role' => $role, 'client_id' => $clientId])->createToken('test')->plainTextToken;
    }

    private function location(string $token, string $name, string $type): int
    {
        return $this->stream('admin/transport-locations', 'save', ['name' => $name, 'type' => $type, 'is_active' => 1], $token)
            ->assertOk()->json('location.id');
    }

    private function transport(string $action, array $data, string $token): TestResponse
    {
        return $this->stream('ops/container-transport', $action, $data, $token);
    }

    private function uploadInterchange(string $action, array $data, string $token): TestResponse
    {
        Auth::forgetGuards();

        return $this->post('/api/streamline', [
            'stream' => 'ops/container-transport', 'action' => $action, 'params' => [],
            ...$data, 'file' => UploadedFile::fake()->create('eir.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token]);
    }

    private function stream(string $stream, string $action, array $data, string $token): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => $stream, 'action' => $action, 'params' => [], ...$data,
        ], ['Authorization' => 'Bearer '.$token]);
    }
}
