<?php

use App\Models\Setting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Warn staff before remarshalling/storage charges start (Kenyan time, see config/app.php).
Schedule::command('cts:charge-alerts')->dailyAt('07:00');

// The daily consignment status report for every open BL, at the time set in
// Settings › Core › Daily report (read when the scheduler runs, so changes apply next minute).
Schedule::command('cts:daily-reports')->dailyAt(rescue(
    fn () => (string) Setting::get('daily_report.send_time', '07:00'),
    '07:00',
    report: false,
));
