<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Models\Bl;
use App\Models\Container;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Notifications\GeneralNotification;
use App\Services\ChargeClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS006: remarshalling/storage start dates, admin rules, holidays, alerts.
 */
class ChargeClockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ChargeClock::forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        ChargeClock::forget();
        parent::tearDown();
    }

    public function test_default_rules_count_from_the_next_day_and_skip_weekends(): void
    {
        $clock = ChargeClock::current();

        // the example agreed in the data model: arrives Fri 4 Dec, 4 free days → Mon 7..Thu 10 → charges from Fri 11
        $this->assertSame('2026-12-11', $clock->startDate(Carbon::parse('2026-12-04'), 4)->toDateString());
        // 0 free days: charges from the first counting day
        $this->assertSame('2026-12-05', $clock->startDate(Carbon::parse('2026-12-04'), 0)->toDateString());
        $this->assertNull($clock->startDate(null, 4));
        $this->assertNull($clock->startDate(Carbon::parse('2026-12-04'), null));
    }

    public function test_public_holidays_are_skipped_recurring_or_one_off(): void
    {
        // seeded by the migration: Christmas (Fri 25 Dec) recurs every year
        $clock = ChargeClock::current();
        // Wed 23 Dec, 3 free days: Thu 24, (Fri 25 holiday, weekend), Mon 28, Tue 29 → from Wed 30
        $this->assertSame('2026-12-30', $clock->startDate(Carbon::parse('2026-12-23'), 3)->toDateString());
        $this->assertTrue($clock->isHoliday(Carbon::parse('2031-12-25')));

        PublicHoliday::query()->create(['date' => '2026-12-08', 'name' => 'Gazetted day', 'is_recurring' => false]);
        ChargeClock::forget();
        $clock = ChargeClock::current();
        // Fri 4 Dec, 4 free days: Mon 7, (Tue 8 holiday), Wed 9, Thu 10, Fri 11 → from Sat 12
        $this->assertSame('2026-12-12', $clock->startDate(Carbon::parse('2026-12-04'), 4)->toDateString());
        $this->assertFalse($clock->isHoliday(Carbon::parse('2027-12-08')));
    }

    public function test_rules_follow_the_settings(): void
    {
        $clock = new ChargeClock([
            'count_from' => 'arrival_day', 'skip_weekends' => false, 'weekend_days' => [6, 7],
            'skip_public_holidays' => false, 'alert_days_before' => 2,
        ]);
        // counts Fri 4, Sat 5, Sun 6, Mon 7 → from Tue 8
        $this->assertSame('2026-12-08', $clock->startDate(Carbon::parse('2026-12-04'), 4)->toDateString());

        // only Sunday is a weekend
        $sundayOnly = new ChargeClock(['count_from' => 'next_day', 'skip_weekends' => true, 'weekend_days' => [7], 'skip_public_holidays' => true, 'alert_days_before' => 2]);
        // Sat 5, (Sun 6), Mon 7, Tue 8, Wed 9 → from Thu 10
        $this->assertSame('2026-12-10', $sundayOnly->startDate(Carbon::parse('2026-12-04'), 4)->toDateString());
    }

    public function test_container_start_dates_follow_arrival_free_days_and_route(): void
    {
        $bl = Bl::factory()->create(['clearance_route' => 'icd', 'remarshalling_free_days' => 2, 'storage_free_days' => 4]);
        $container = Container::factory()->for($bl)->create(['discharged_at' => '2026-12-02', 'arrived_icd_at' => '2026-12-04']);

        $this->assertSame('2026-12-09', $container->remarshalling_starts_on->toDateString()); // Mon 7, Tue 8
        $this->assertSame('2026-12-11', $container->storage_starts_on->toDateString());

        // its own free days win over the BL's
        $container->update(['storage_free_days' => 1]);
        $this->assertSame('2026-12-08', $container->fresh()->storage_starts_on->toDateString());

        // direct clearance runs from discharge at Mombasa (Wed 2 Dec: Thu 3, Fri 4 → from Sat 5)
        $container->update(['clearance_route' => 'direct']);
        $this->assertSame('2026-12-05', $container->fresh()->remarshalling_starts_on->toDateString());

        // no arrival yet: no dates
        $this->assertNull(Container::factory()->for($bl)->create()->storage_starts_on);
    }

    public function test_changing_a_bls_free_days_updates_its_containers(): void
    {
        $bl = Bl::factory()->create(['storage_free_days' => 4]);
        $container = Container::factory()->for($bl)->create(['arrived_icd_at' => '2026-12-04']);
        $this->assertSame('2026-12-11', $container->storage_starts_on->toDateString());

        $this->stream('ops/bls', 'update', [], $this->staffToken(), [
            'id' => $bl->id, 'bl_number' => $bl->bl_number, 'client_id' => $bl->client_id,
            'mode' => 'sea', 'clearance_route' => 'icd', 'storage_free_days' => 2, 'remarshalling_free_days' => 4,
        ])->assertOk();

        $this->assertSame('2026-12-09', $container->fresh()->storage_starts_on->toDateString());
    }

    public function test_admin_settings_recalculate_containers_still_at_the_icd(): void
    {
        $bl = Bl::factory()->create(['storage_free_days' => 4, 'remarshalling_free_days' => 4]);
        $atIcd = Container::factory()->for($bl)->create(['arrived_icd_at' => '2026-12-04']);
        $gone = Container::factory()->for($bl)->create(['arrived_icd_at' => '2026-12-04']);
        $gone->changeStatus(ContainerStatus::Loaded, Carbon::parse('2026-12-06'));
        $token = $this->adminToken(['view', 'update']);

        $this->stream('admin/charge-clock', 'get', [], $token)->assertOk()->assertJsonPath('settings.count_from', 'next_day');

        $this->stream('admin/charge-clock', 'update', [], $token, [
            'count_from' => 'arrival_day', 'skip_weekends' => false, 'weekend_days' => [6, 7],
            'skip_public_holidays' => true, 'alert_days_before' => 1,
        ])->assertOk()->assertJsonPath('recalculated', 1)->assertJsonPath('settings.skip_weekends', false);

        $this->assertSame('2026-12-08', $atIcd->fresh()->storage_starts_on->toDateString());
        $this->assertSame('2026-12-11', $gone->fresh()->storage_starts_on->toDateString()); // left before the change

        $this->stream('admin/charge-clock', 'preview', [], $token, ['arrival' => '2026-12-04', 'free_days' => 2])
            ->assertOk()->assertJsonPath('starts_on', '2026-12-06')->assertJsonPath('free_days_used', ['2026-12-04', '2026-12-05']);
    }

    public function test_holiday_changes_recalculate_and_only_admins_manage_them(): void
    {
        $container = Container::factory()->for(Bl::factory()->create(['storage_free_days' => 4]))->create(['arrived_icd_at' => '2026-12-04']);
        $token = $this->adminToken(['view', 'update'], ['list', 'create', 'update', 'delete']);

        $id = $this->stream('admin/public-holidays', 'create', [], $token, ['date' => '2026-12-08', 'name' => 'Gazetted day'])
            ->assertOk()->json('holiday.id');
        $this->assertSame('2026-12-12', $container->fresh()->storage_starts_on->toDateString());

        $this->stream('admin/public-holidays', 'list', [], $token)->assertOk()->assertJsonPath('data.total', 9); // 8 seeded + 1

        $this->stream('admin/public-holidays', 'destroy', [], $token, ['id' => $id])->assertOk();
        $this->assertSame('2026-12-11', $container->fresh()->storage_starts_on->toDateString());

        $staff = $this->staffToken();
        $this->stream('admin/public-holidays', 'create', [], $staff, ['date' => '2026-12-08', 'name' => 'X'])->assertForbidden();
        $this->stream('admin/charge-clock', 'update', [], $staff, ['count_from' => 'arrival_day'])->assertForbidden();
    }

    public function test_charge_state_on_the_container(): void
    {
        Carbon::setTestNow('2026-12-09 09:00');
        $container = Container::factory()->for(Bl::factory()->create(['remarshalling_free_days' => 1, 'storage_free_days' => 4]))
            ->create(['arrived_icd_at' => '2026-12-04']);

        // remarshalling from Tue 8 (running), storage from Fri 11 (in 2 days: due soon)
        $this->assertSame('running', $container->charges['remarshalling']['state']);
        $this->assertSame(['starts_on' => '2026-12-11', 'state' => 'due_soon'], $container->charges['storage']);

        $container->changeStatus(ContainerStatus::Loaded, now());
        $this->assertSame('none', $container->fresh()->charges['storage']['state']);
    }

    public function test_alerts_warn_back_office_once_per_start_date(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-09 07:00');
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $client = User::factory()->create(['role' => User::ROLE_CLIENT]);
        $bl = Bl::factory()->create(['remarshalling_free_days' => 10, 'storage_free_days' => 4]);
        $soon = Container::factory()->for($bl)->create(['arrived_icd_at' => '2026-12-04']);     // storage from Fri 11
        Container::factory()->for($bl)->create(['arrived_icd_at' => '2026-12-08']);             // storage from Mon 14: not yet
        $loaded = Container::factory()->for($bl)->create(['arrived_icd_at' => '2026-12-04']);
        $loaded->changeStatus(ContainerStatus::Loaded, now());

        $this->artisan('cts:charge-alerts')->assertSuccessful();

        Notification::assertSentTo($staff, GeneralNotification::class, function (GeneralNotification $n) use ($soon) {
            $text = json_encode($n);

            return str_contains($text, $soon->container_number) && str_contains($text, 'Fri 11 Dec (in 2 days)');
        });
        Notification::assertNotSentTo($client, GeneralNotification::class);
        Notification::assertCount(1);
        $this->assertSame('2026-12-11', $soon->fresh()->storage_alerted_for->toDateString());

        // the same start date is not warned about twice
        $this->artisan('cts:charge-alerts')->assertSuccessful();
        Notification::assertCount(1);

        // the date moves (free days changed): warn again
        $soon->update(['storage_free_days' => 3]);
        $this->artisan('cts:charge-alerts')->assertSuccessful();
        Notification::assertCount(2);
    }

    /**
     * @param  array<int, string>  $chargeClock
     * @param  array<int, string>  $holidays
     */
    private function adminToken(array $chargeClock, array $holidays = []): string
    {
        $department = Department::query()->create(['name' => 'Settings admins']);
        $permissions = array_merge(
            ['charge_clock'],
            array_map(fn ($p) => "charge_clock.{$p}", $chargeClock),
            $holidays ? ['public_holidays'] : [],
            array_map(fn ($p) => "public_holidays.{$p}", $holidays),
        );
        DepartmentPermission::query()->create([
            'department_id' => $department->id, 'module' => 'settings',
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);

        return User::factory()->create(['role' => 'admin', 'department_id' => $department->id])->createToken('t')->plainTextToken;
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
