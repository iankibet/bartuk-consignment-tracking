<?php

namespace Tests\Feature;

use App\Enums\BlStatus;
use App\Enums\ContainerStatus;
use App\Mail\DailyStatusReport;
use App\Models\Bl;
use App\Models\Client;
use App\Models\Container;
use App\Models\DailyReport;
use App\Models\Setting;
use App\Models\User;
use App\Models\Voyage;
use App\Services\ChargeClock;
use App\Services\DailyReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS009: the daily status report per BL.
 */
class DailyReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        ChargeClock::forget();
        Carbon::setTestNow('2026-12-07 07:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_report_covers_the_eight_required_items(): void
    {
        $bl = $this->bl();
        $boxes = $bl->containers()->orderBy('container_number')->get();
        $boxes[0]->changeStatus(ContainerStatus::Discharged, Carbon::parse('2026-12-01'));
        $boxes[0]->changeStatus(ContainerStatus::AtIcd, Carbon::parse('2026-12-02'));
        $bl->authorityReleases()->create(['authority' => 'kra_customs', 'released_at' => '2026-12-03', 'reference' => 'RO-1']);
        $bl->charges()->create(['authority' => 'kpa', 'description' => 'Wharfage', 'amount' => 100000, 'currency' => 'KES', 'status' => 'paid', 'paid_at' => '2026-12-04']);
        $bl->refreshClearance();
        $bl->issues()->create(['kind' => 'query', 'title' => 'HS code query', 'raised_at' => now()]);

        $r = DailyReports::snapshot($bl->fresh());

        $this->assertSame(['2026-11-30', '2026-12-01'], [$r['eta'], $r['ata']]);                       // 1, 2
        $c = collect($r['containers'])->firstWhere('number', $boxes[0]->container_number);
        $this->assertSame(['2026-12-01', '2026-12-02'], [$c['discharged_at'], $c['arrived_at']]);       // 3, 4
        $this->assertSame('2026-12-05', $c['storage_from']);                                            // 5: 2 free days from Wed 2 Dec (Thu 3, Fri 4) -> Sat 5
        $this->assertSame('2026-12-03', $r['released_at']);                                             // 6
        $this->assertSame('paid', $r['kpa_status']);                                                    // 7
        $this->assertSame([$boxes[0]->container_number], array_column($r['ready_to_load'], 'number')); // 8
        $this->assertSame('HS code query', $r['issues'][0]['title']);
        $this->assertSame([], $r['missing_documents']); // no category on this BL
        $this->assertNotEmpty($r['changes']);
    }

    public function test_changes_are_only_what_happened_since_the_last_report(): void
    {
        $bl = $this->bl();
        $box = $bl->containers()->first();
        $box->changeStatus(ContainerStatus::Discharged, now()->subHours(3));

        DailyReports::send($bl);
        Mail::assertSent(DailyStatusReport::class, fn ($m) => $m->hasTo('imports@steel.test') && str_contains(json_encode($m->report['changes']), 'Discharged at Mombasa'));

        Carbon::setTestNow('2026-12-08 07:00');
        $box->changeStatus(ContainerStatus::AtIcd, now()->subHour());
        $changes = DailyReports::snapshot($bl->fresh())['changes'];
        $this->assertSame(['At ICD'], array_column($changes, 'text'));
        $this->assertSame($box->container_number, $changes[0]['container']);
    }

    public function test_the_daily_run_sends_each_open_bl_once_and_logs_skips(): void
    {
        $bl = $this->bl(['daily_report_enabled' => true]);
        $closed = $this->bl(['bl_number' => 'CLOSED1', 'daily_report_enabled' => true]);
        $closed->changeStatus(BlStatus::Closed, now());
        $noEmail = Bl::factory()->create(['daily_report_enabled' => true, 'client_id' => Client::factory()->create(['report_emails' => [], 'email' => null])->id]);
        $switchedOff = $this->bl(['bl_number' => 'OFF1']); // off by default
        Setting::put('daily_report.bcc', 'ops@agency.test');

        $this->artisan('cts:daily-reports')->assertSuccessful();
        Mail::assertSent(DailyStatusReport::class, 1);
        Mail::assertSent(DailyStatusReport::class, fn ($m) => $m->hasBcc('ops@agency.test') && $m->report['bl']['number'] === $bl->bl_number);
        $this->assertSame('sent', DailyReport::query()->where('bl_id', $bl->id)->value('status'));
        $this->assertSame('skipped', DailyReport::query()->where('bl_id', $noEmail->id)->value('status'));
        $this->assertFalse(DailyReport::query()->where('bl_id', $closed->id)->exists());
        $this->assertFalse(DailyReport::query()->where('bl_id', $switchedOff->id)->exists());

        // running again the same day sends nothing new
        $this->artisan('cts:daily-reports')->assertSuccessful();
        Mail::assertSent(DailyStatusReport::class, 1);

        // switched off
        Setting::put('daily_report.enabled', false);
        Carbon::setTestNow('2026-12-08 07:00');
        $this->artisan('cts:daily-reports')->assertSuccessful();
        Mail::assertSent(DailyStatusReport::class, 1);
    }

    public function test_the_email_renders(): void
    {
        $bl = $this->bl();
        $html = (new DailyStatusReport(DailyReports::snapshot($bl)))->render();

        $this->assertStringContainsString("BL {$bl->bl_number}", $html);
        $this->assertStringContainsString('Ready for loading', $html);
        $this->assertStringContainsString('Remarshalling from', $html);
        $this->assertSame("Status update: BL {$bl->bl_number} (Steel Co) · 7 Dec 2026", (new DailyStatusReport(DailyReports::snapshot($bl)))->envelope()->subject);
    }

    public function test_staff_preview_and_send_now_and_clients_see_their_sent_reports(): void
    {
        $bl = $this->bl();
        $staff = User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;

        $this->stream('preview', [$bl->id], $staff)->assertOk()->assertJsonPath('recipients', ['imports@steel.test']);
        $this->stream('sendNow', [$bl->id], $staff)->assertOk()->assertJsonPath('message', 'Report sent to imports@steel.test');
        $id = DailyReport::query()->value('id');

        $client = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $bl->client_id])->createToken('t')->plainTextToken;
        $this->stream('list', [$bl->id], $client)->assertOk()->assertJsonCount(1, 'data.data');
        $this->assertStringContainsString($bl->bl_number, $this->stream('show', [$id], $client)->assertOk()->json('html'));
        $this->stream('preview', [$bl->id], $client)->assertForbidden();
        $this->stream('sendNow', [$bl->id], $client)->assertForbidden();

        $other = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => Client::factory()->create()->id])->createToken('t')->plainTextToken;
        $this->stream('show', [$id], $other)->assertNotFound();
    }

    public function test_staff_switch_a_bls_report_on_and_off(): void
    {
        $bl = $this->bl();
        $this->assertFalse($bl->daily_report_enabled);
        $staff = User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;

        $this->stream('summary', [$bl->id], $staff)->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('recipients', ['imports@steel.test']);
        $this->stream('setEnabled', [$bl->id], $staff, ['enabled' => true])->assertOk()->assertJsonPath('enabled', true);
        $this->assertTrue($bl->fresh()->daily_report_enabled);

        $client = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $bl->client_id])->createToken('t')->plainTextToken;
        $this->stream('summary', [$bl->id], $client)->assertOk()->assertJsonPath('enabled', true);
        $this->stream('setEnabled', [$bl->id], $client, ['enabled' => false])->assertForbidden();
    }

    /** @param  array<string, mixed>  $attributes */
    private function bl(array $attributes = []): Bl
    {
        $client = Client::query()->firstOrCreate(['name' => 'Steel Co'], ['report_emails' => ['imports@steel.test'], 'is_active' => true]);
        $voyage = Voyage::query()->firstOrCreate(['vessel_name' => 'MSC Daniela', 'voyage_number' => 'NX548R'], ['eta' => '2026-11-30', 'ata' => '2026-12-01']);
        $bl = Bl::factory()->create(['client_id' => $client->id, 'voyage_id' => $voyage->id, 'storage_free_days' => 2, 'remarshalling_free_days' => 2, ...$attributes]);
        Container::factory()->for($bl)->count(2)->create();

        return $bl->fresh();
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $action, array $params, string $token, array $data = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', ['stream' => 'ops/daily-reports', 'action' => $action, 'params' => $params, ...$data], ['Authorization' => 'Bearer '.$token]);
    }
}
