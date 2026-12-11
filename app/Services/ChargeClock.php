<?php

namespace App\Services;

use App\Enums\ClearanceRoute;
use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Models\PublicHoliday;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Works out when remarshalling and storage charges start for a container:
 * arrival + free days, counted by the admin's rules (Settings › Core ›
 * Charge clock). Used everywhere (pages, alerts, the daily report) so they agree.
 *
 * Counting, with the defaults: day 1 is the day after arrival; Saturdays,
 * Sundays and public holidays don't use up a free day; charges start the
 * calendar day after the last free day.
 *   Arrives Fri 4 Dec, 4 free days → Mon 7, Tue 8, Wed 9, Thu 10 → charges from Fri 11 Dec.
 */
class ChargeClock
{
    /** Statuses after which a container has left the ICD/CFS/port: its charges no longer run. */
    public const OUT_STATUSES = [ContainerStatus::Loaded, ContainerStatus::Delivered, ContainerStatus::EmptyReturned, ContainerStatus::Closed];

    /** @var array<string, true> */
    private array $exactHolidays = [];

    /** @var array<string, true> month-day keys */
    private array $recurringHolidays = [];

    /**
     * @param  array{count_from: string, skip_weekends: bool, weekend_days: array<int, int>, skip_public_holidays: bool, alert_days_before: int}  $settings
     */
    public function __construct(public readonly array $settings, iterable $holidays = [])
    {
        foreach ($holidays as $holiday) {
            $date = Carbon::parse($holiday->date);
            $holiday->is_recurring
                ? $this->recurringHolidays[$date->format('m-d')] = true
                : $this->exactHolidays[$date->toDateString()] = true;
        }
    }

    private static ?self $current = null;

    /** The clock with the current settings and holidays (loaded once per request). */
    public static function current(): self
    {
        return self::$current ??= new self(Setting::group('charge_clock'), PublicHoliday::query()->get(['date', 'is_recurring']));
    }

    /** Drop the loaded clock after settings or holidays change. */
    public static function forget(): void
    {
        self::$current = null;
    }

    /** The first chargeable day, or null when arrival or free days are unknown. */
    public function startDate(?CarbonInterface $arrival, ?int $freeDays): ?Carbon
    {
        if (! $arrival || $freeDays === null) {
            return null;
        }

        $day = Carbon::parse($arrival)->startOfDay();
        if (($this->settings['count_from'] ?? 'next_day') === 'next_day') {
            $day->addDay();
        }

        $counted = 0;
        while ($counted < $freeDays) {
            if ($this->counts($day)) {
                $counted++;
            }
            $day->addDay();
        }

        return $day; // the calendar day after the last free day
    }

    /** Whether this day uses up a free day. */
    public function counts(CarbonInterface $day): bool
    {
        if (($this->settings['skip_weekends'] ?? true) && in_array($day->isoWeekday(), array_map('intval', $this->settings['weekend_days'] ?? [6, 7]), true)) {
            return false;
        }

        return ! (($this->settings['skip_public_holidays'] ?? true) && $this->isHoliday($day));
    }

    public function isHoliday(CarbonInterface $day): bool
    {
        return isset($this->exactHolidays[$day->toDateString()]) || isset($this->recurringHolidays[$day->format('m-d')]);
    }

    /** The date the free period runs from: ICD/CFS arrival, or discharge for direct clearance. */
    public static function arrivalOf(Container $container): ?CarbonInterface
    {
        return match ($container->clearanceRoute()) {
            ClearanceRoute::Direct => $container->discharged_at,
            ClearanceRoute::Icd, ClearanceRoute::Cfs => $container->arrived_icd_at,
            null => null,
        };
    }

    /** Set the container's start dates (not saved). */
    public function apply(Container $container): void
    {
        $arrival = self::arrivalOf($container);
        $container->remarshalling_starts_on = $this->startDate($arrival, $container->remarshalling_free_days ?? $container->bl?->remarshalling_free_days)?->toDateString();
        $container->storage_starts_on = $this->startDate($arrival, $container->storage_free_days ?? $container->bl?->storage_free_days)?->toDateString();
    }

    /**
     * Recalculate every container still at the port/ICD/CFS (after a settings
     * or holiday change). Returns how many changed.
     */
    public function recalculateOpen(): int
    {
        $changed = 0;
        Container::query()
            ->whereNotIn('status', array_map(fn (ContainerStatus $s) => $s->value, self::OUT_STATUSES))
            ->with('bl')
            ->chunkById(200, function ($containers) use (&$changed): void {
                foreach ($containers as $container) {
                    $this->apply($container);
                    if ($container->isDirty(['remarshalling_starts_on', 'storage_starts_on'])) {
                        $container->saveQuietly();
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    /**
     * How a charge stands today for a container: none (dates unknown or the box
     * has left), free, due_soon (within the alert window) or running.
     */
    public function state(Container $container, ?CarbonInterface $startsOn, ?CarbonInterface $today = null): string
    {
        if (! $startsOn || in_array($container->status, self::OUT_STATUSES, true)) {
            return 'none';
        }
        $today = Carbon::parse($today ?? now())->startOfDay();
        $daysLeft = (int) $today->diffInDays(Carbon::parse($startsOn)->startOfDay(), false);

        return match (true) {
            $daysLeft <= 0 => 'running',
            $daysLeft <= (int) ($this->settings['alert_days_before'] ?? 2) => 'due_soon',
            default => 'free',
        };
    }
}
