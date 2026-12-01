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
];
