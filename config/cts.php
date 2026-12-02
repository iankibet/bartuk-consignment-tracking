<?php

/*
| Defaults for the consignment tracking settings. Admins override them at
| Settings › Core (stored in the `settings` table); these apply until then.
*/
return [
    'charge_clock' => [
        // 'next_day': day 1 of the free period is the day after arrival; 'arrival_day': the arrival day itself.
        'count_from' => 'next_day',
        'skip_weekends' => true,
        // ISO weekdays that count as weekend (6 = Saturday, 7 = Sunday).
        'weekend_days' => [6, 7],
        'skip_public_holidays' => true,
        // Warn staff this many days before remarshalling/storage charges start.
        'alert_days_before' => 2,
    ],

    'daily_report' => [
        // Send the daily status report for every open BL.
        'enabled' => true,
        // Local time (config/app.php timezone) the reports go out.
        'send_time' => '07:00',
        // Optional address that gets a blind copy of every report (e.g. the agency's ops inbox).
        'bcc' => null,
    ],
];
