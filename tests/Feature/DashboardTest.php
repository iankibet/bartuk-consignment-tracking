<?php

namespace Tests\Feature;

use App\Enums\BlStatus;
use App\Enums\ContainerStatus;
use App\Models\Bl;
use App\Models\Container;
use App\Models\User;
use App\Models\Voyage;
use App\Services\ChargeClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS010: the ops dashboard.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        ChargeClock::forget();
        Carbon::setTestNow('2026-12-09 09:00'); // Wednesday
        $this->token = User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_summary_counts_open_bls_by_stage_and_what_needs_doing(): void
    {
        Bl::factory()->count(2)->create();
        $arrived = Bl::factory()->create(['released_at' => '2026-12-08', 'kpa_charges_status' => 'paid', 'storage_free_days' => 4, 'remarshalling_free_days' => 4]);
        $arrived->changeStatus(BlStatus::Arrived, now());
        Bl::factory()->create()->changeStatus(BlStatus::Closed, now());

        // storage running (arrived Mon 30 Nov, 4 free days: Tue 1..Fri 4 -> from Sat 5 Dec) and cleared for loading
        $running = Container::factory()->for($arrived)->create();
        $running->changeStatus(ContainerStatus::AtIcd, Carbon::parse('2026-11-30'));
        // storage soon (arrived Fri 4 Dec -> Mon 7, Tue 8, Wed 9, Thu 10 -> from Fri 11)
        $soon = Container::factory()->for($arrived)->create();
        $soon->changeStatus(ContainerStatus::AtIcd, Carbon::parse('2026-12-04'));
        $arrived->issues()->create(['kind' => 'hold', 'title' => 'KEBS hold', 'container_id' => $running->id, 'raised_at' => now()]);

        $s = $this->stream('summary')->assertOk()->json();

        $this->assertSame(3, $s['open_bls']);
        $stages = collect($s['stages'])->pluck('count', 'status');
        $this->assertSame(2, $stages['awaiting_documents']);
        $this->assertSame(1, $stages['arrived']);
        $this->assertArrayNotHasKey('closed', $stages->all());
        $this->assertSame(1, $s['storage_running']);
        $this->assertSame(1, $s['storage_soon']);
        $this->assertSame(1, $s['loadable']);        // the held container isn't
        $this->assertSame(1, $s['open_holds']);

        $charges = $this->stream('charges')->json('data.data');
        $this->assertSame([$running->id, $soon->id], array_column($charges, 'id'));
        $this->assertSame('running', $charges[0]['charges']['storage']['state']);
    }

    public function test_arrivals_in_the_next_week(): void
    {
        $due = Voyage::query()->create(['vessel_name' => 'MSC Daniela', 'voyage_number' => 'A1', 'eta' => '2026-12-12']);
        $later = Voyage::query()->create(['vessel_name' => 'Maersk K', 'voyage_number' => 'B2', 'eta' => '2026-12-30']);
        $landed = Voyage::query()->create(['vessel_name' => 'CMA X', 'voyage_number' => 'C3', 'eta' => '2026-12-10', 'ata' => '2026-12-08']);
        $mine = Bl::factory()->create(['voyage_id' => $due->id]);
        Bl::factory()->create(['voyage_id' => $later->id]);
        Bl::factory()->create(['voyage_id' => $landed->id]);
        $overridden = Bl::factory()->create(['voyage_id' => $later->id, 'eta_override' => '2026-12-11']);

        $this->assertSame(2, $this->stream('summary')->json('arriving_7_days'));
        $this->assertSame([$overridden->id, $mine->id], array_column($this->stream('arriving')->json('data.data'), 'id'));
    }

    public function test_clients_have_no_dashboard(): void
    {
        $client = User::factory()->create(['role' => User::ROLE_CLIENT])->createToken('t')->plainTextToken;
        $this->stream('summary', $client)->assertForbidden();
    }

    private function stream(string $action, ?string $token = null): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', ['stream' => 'ops/dashboard', 'action' => $action, 'params' => []], ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }
}
