<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Models\Bl;
use App\Models\Container;
use App\Models\TransportLocation;
use App\Models\Truck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS008: FIFO loading queue per BL.
 */
class LoadingQueueTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
    }

    public function test_only_released_kpa_paid_unheld_containers_on_the_ground_queue_in_arrival_order(): void
    {
        $bl = $this->clearedBl();
        $second = $this->atIcd($bl, '2026-11-28');
        $first = $this->atIcd($bl, '2026-11-26');
        $third = $this->atIcd($bl, '2026-11-29');
        Container::factory()->for($bl)->create(); // still on the vessel: not in any list

        $rows = $this->stream('queue')->assertOk()->json('data.data');
        $this->assertSame([$first->id, $second->id, $third->id], array_column($rows, 'id'));
        $this->assertSame([1, 2, 3], array_map('intval', array_column($rows, 'queue_position')));
        $this->assertSame('2026-11-26', $rows[0]['arrived_on']);

        // searching keeps the real positions
        $found = $this->stream('queue', ['filter_value' => $third->container_number])->json('data.data');
        $this->assertSame([3], array_map('intval', array_column($found, 'queue_position')));

        // positions are per BL
        $otherBl = $this->clearedBl();
        $this->atIcd($otherBl, '2026-11-20');
        $positions = collect($this->stream('queue')->json('data.data'))->groupBy('bl_id')->map(fn ($r) => $r->pluck('queue_position')->map(fn ($p) => (int) $p)->all());
        $this->assertSame([1], $positions[$otherBl->id]);
        $this->assertSame([1, 2, 3], $positions[$bl->id]);
    }

    public function test_containers_wait_until_released_paid_and_free_of_holds(): void
    {
        $notReleased = Bl::factory()->create(['kpa_charges_status' => 'paid']);
        $unpaid = Bl::factory()->create(['released_at' => '2026-11-30', 'kpa_charges_status' => 'assessed']);
        $held = $this->clearedBl();
        $held->issues()->create(['kind' => 'hold', 'title' => 'KEBS hold', 'raised_at' => now()]);
        $boxUnpaid = $this->clearedBl();

        $a = $this->atIcd($notReleased, '2026-11-26');
        $b = $this->atIcd($unpaid, '2026-11-26');
        $c = $this->atIcd($held, '2026-11-26');
        $d = $this->atIcd($boxUnpaid, '2026-11-26');
        $boxUnpaid->charges()->create(['container_id' => $d->id, 'authority' => 'kpa', 'description' => 'Storage', 'amount' => 100, 'currency' => 'USD', 'status' => 'assessed']);

        $this->assertSame([], $this->stream('queue')->json('data.data'));
        $waiting = collect($this->stream('waiting')->json('data.data'))->keyBy('id');
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id, $d->id], $waiting->keys()->all());
        $this->assertNull($waiting[$a->id]['bl_released_at']);
        $this->assertSame('assessed', $waiting[$b->id]['kpa_charges_status']);
        $this->assertSame(1, (int) $waiting[$c->id]['open_holds']);
        $this->assertSame(1, (int) $waiting[$d->id]['unpaid_container_kpa']);

        // a hold on another container of the BL doesn't block this one
        $held->issues()->first()->update(['container_id' => Container::factory()->for($held)->create()->id]);
        $this->assertSame([$c->id], array_column($this->stream('queue')->json('data.data'), 'id'));

        $this->assertSame(['status' => 'success', 'loadable' => 1, 'ready' => 0, 'waiting' => 3], $this->stream('counts')->json());
    }

    public function test_direct_clearance_containers_queue_from_discharge(): void
    {
        $bl = $this->clearedBl(['clearance_route' => 'direct']);
        $box = Container::factory()->for($bl)->create();
        $box->changeStatus(ContainerStatus::Discharged, Carbon::parse('2026-11-27'));

        $rows = $this->stream('queue')->json('data.data');
        $this->assertSame([$box->id], array_column($rows, 'id'));
        $this->assertSame('2026-11-27', $rows[0]['arrived_on']);
    }

    public function test_mark_ready_then_loaded_in_any_order(): void
    {
        $bl = $this->clearedBl();
        $first = $this->atIcd($bl, '2026-11-26');
        $second = $this->atIcd($bl, '2026-11-27');
        $waitingBox = $this->atIcd(Bl::factory()->create(), '2026-11-26');

        $this->stream('mark', ['ids' => [$first->id, $second->id], 'status' => 'ready_to_load'])->assertOk()->assertJsonPath('updated', 2);
        $this->assertSame(ContainerStatus::ReadyToLoad, $first->fresh()->status);
        $this->assertCount(2, $this->stream('queue', ['state' => 'ready'])->json('data.data'));

        // not cleared: refused
        $this->stream('mark', ['ids' => [$waitingBox->id], 'status' => 'ready_to_load'])->assertStatus(422);

        $this->stream('mark', ['ids' => [$second->id], 'status' => 'loaded'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $pickup = TransportLocation::query()->create(['name' => 'ICD', 'type' => 'icd']);
        $yard = TransportLocation::query()->create(['name' => 'Yard', 'type' => 'yard']);
        $truck = Truck::query()->create(['registration' => 'KDN123A', 'transporter' => 'Carrier']);
        $assignment = ['origin_id' => $pickup->id, 'destination_id' => $yard->id, 'truck_id' => $truck->id];
        $second->movements()->create($assignment);

        // the order is guidance: #2 can load before #1, without a prompt or note
        $this->stream('mark', ['ids' => [$second->id], 'status' => 'loaded', 'occurred_at' => '2026-12-01 08:00'])->assertOk();
        $second->refresh();
        $this->assertSame(ContainerStatus::Loaded, $second->status);
        $this->assertSame('2026-12-01', $second->loaded_at->toDateString());
        $this->assertNull($second->statusEvents()->where('to_value', 'loaded')->firstOrFail()->remarks);

        // loaded boxes leave the queue
        $first->movements()->create($assignment);
        $this->stream('mark', ['ids' => [$first->id], 'status' => 'loaded'])->assertOk();
        $this->assertSame([], $this->stream('queue')->json('data.data'));
    }

    public function test_clients_have_no_access_to_the_queue(): void
    {
        $client = User::factory()->create(['role' => User::ROLE_CLIENT])->createToken('t')->plainTextToken;
        $this->stream('queue', [], $client)->assertForbidden();
        $this->stream('mark', ['ids' => [1], 'status' => 'loaded'], $client)->assertForbidden();
    }

    /** @param  array<string, mixed>  $attributes */
    private function clearedBl(array $attributes = []): Bl
    {
        return Bl::factory()->create(['released_at' => '2026-11-30', 'kpa_charges_status' => 'paid', ...$attributes]);
    }

    private function atIcd(Bl $bl, string $arrived): Container
    {
        $container = Container::factory()->for($bl)->create();
        $container->changeStatus(ContainerStatus::AtIcd, Carbon::parse($arrived));

        return $container->fresh();
    }

    /** @param  array<string, mixed>  $data */
    private function stream(string $action, array $data = [], ?string $token = null): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', ['stream' => 'ops/loading-queue', 'action' => $action, 'params' => [], ...$data],
            ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }
}
