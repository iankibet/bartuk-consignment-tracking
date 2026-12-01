<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A day the charge clock can skip. Recurring holidays repeat on the same day
 * and month every year; moveable ones (Easter, Idd) and one-off gazetted
 * days are entered for their year.
 */
#[Fillable(['date', 'name', 'is_recurring'])]
class PublicHoliday extends Model
{
    /** Kenya's fixed-date public holidays, used to seed the list. */
    public const KENYA_FIXED = [
        '01-01' => "New Year's Day",
        '05-01' => 'Labour Day',
        '06-01' => 'Madaraka Day',
        '10-10' => 'Mazingira Day',
        '10-20' => 'Mashujaa Day',
        '12-12' => 'Jamhuri Day',
        '12-25' => 'Christmas Day',
        '12-26' => 'Boxing Day',
    ];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'is_recurring' => 'boolean'];
    }
}
