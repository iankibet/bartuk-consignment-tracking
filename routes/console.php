<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Warn staff before remarshalling/storage charges start (Kenyan time, see config/app.php).
Schedule::command('cts:charge-alerts')->dailyAt('07:00');
