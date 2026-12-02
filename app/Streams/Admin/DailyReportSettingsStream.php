<?php

namespace App\Streams\Admin;

use App\Models\Setting;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\Validator;

/** Settings › Core › Daily report. */
#[Permission('settings')]
class DailyReportSettingsStream extends Stream
{
    /** @return array{status: string, settings: array<string, mixed>} */
    #[Permission('settings.daily_report.view')]
    public function get(): array
    {
        return ['status' => 'success', 'settings' => Setting::group('daily_report')];
    }

    /** @return array{status: string, settings: array<string, mixed>, message: string} */
    #[Permission('settings.daily_report.update')]
    public function update(): array
    {
        $data = Validator::validate(request()->all(), [
            'enabled' => ['required', 'boolean'],
            'send_time' => ['required', 'date_format:H:i'],
            'bcc' => ['nullable', 'email', 'max:255'],
        ], ['send_time.date_format' => 'Use a time like 07:00.']);

        Setting::put('daily_report.enabled', (bool) $data['enabled'], auth()->user());
        Setting::put('daily_report.send_time', $data['send_time'], auth()->user());
        Setting::put('daily_report.bcc', $data['bcc'] ?: null, auth()->user());
        ShRepository::storeLog('daily_report_settings_updated', 'Updated the daily report settings', auth()->user());

        return ['status' => 'success', 'settings' => Setting::group('daily_report'), 'message' => 'Saved'];
    }
}
