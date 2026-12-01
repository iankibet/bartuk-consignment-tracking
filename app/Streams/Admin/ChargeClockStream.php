<?php

namespace App\Streams\Admin;

use App\Models\Setting;
use App\Services\ChargeClock;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Settings › Core › Charge clock: how free days are counted.
 * Saving recalculates the start dates of containers still at the port/ICD/CFS.
 */
#[Permission('settings')]
class ChargeClockStream extends Stream
{
    /** @return array{status: string, settings: array<string, mixed>} */
    #[Permission('settings.charge_clock.view')]
    public function get(): array
    {
        return ['status' => 'success', 'settings' => Setting::group('charge_clock')];
    }

    /** @return array{status: string, settings: array<string, mixed>, recalculated: int, message: string} */
    #[Permission('settings.charge_clock.update')]
    public function update(): array
    {
        $data = Validator::validate(request()->all(), [
            'count_from' => ['required', Rule::in(['next_day', 'arrival_day'])],
            'skip_weekends' => ['required', 'boolean'],
            'weekend_days' => ['nullable', 'array'],
            'weekend_days.*' => ['integer', 'between:1,7'],
            'skip_public_holidays' => ['required', 'boolean'],
            'alert_days_before' => ['required', 'integer', 'min:0', 'max:14'],
        ]);
        $data['skip_weekends'] = (bool) $data['skip_weekends'];
        $data['skip_public_holidays'] = (bool) $data['skip_public_holidays'];
        $data['weekend_days'] = array_values(array_unique(array_map('intval', $data['weekend_days'] ?? [6, 7])));
        $data['alert_days_before'] = (int) $data['alert_days_before'];

        foreach ($data as $key => $value) {
            Setting::put("charge_clock.{$key}", $value, auth()->user());
        }
        ChargeClock::forget();
        $recalculated = ChargeClock::current()->recalculateOpen();
        ShRepository::storeLog('charge_clock_updated', "Updated the charge clock settings ({$recalculated} container(s) recalculated)", auth()->user());

        return [
            'status' => 'success',
            'settings' => Setting::group('charge_clock'),
            'recalculated' => $recalculated,
            'message' => "Saved. {$recalculated} container(s) got new start dates.",
        ];
    }

    /**
     * Try the rules: when would charges start for this arrival and free days?
     *
     * @return array{status: string, starts_on: ?string, free_days_used: array<int, string>}
     */
    #[Permission('settings.charge_clock.view')]
    public function preview(): array
    {
        $data = Validator::validate(request()->all(), [
            'arrival' => ['required', 'date'],
            'free_days' => ['required', 'integer', 'min:0', 'max:60'],
        ]);

        $clock = ChargeClock::current();
        $start = $clock->startDate(Carbon::parse($data['arrival']), (int) $data['free_days']);

        // list the days that used up a free day, for the explanation on the page
        $used = [];
        $day = Carbon::parse($data['arrival'])->startOfDay();
        if ($clock->settings['count_from'] === 'next_day') {
            $day->addDay();
        }
        for (; $day->lt($start); $day->addDay()) {
            if ($clock->counts($day)) {
                $used[] = $day->toDateString();
            }
        }

        return ['status' => 'success', 'starts_on' => $start->toDateString(), 'free_days_used' => $used];
    }
}
