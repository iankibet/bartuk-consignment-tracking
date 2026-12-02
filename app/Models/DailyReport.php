<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['bl_id', 'client_id', 'report_date', 'status', 'sent_to', 'sent_at', 'snapshot', 'error', 'sent_by'])]
class DailyReport extends Model
{
    /** @return BelongsTo<Bl, $this> */
    public function bl(): BelongsTo
    {
        return $this->belongsTo(Bl::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    protected function casts(): array
    {
        return ['report_date' => 'date:Y-m-d', 'sent_at' => 'datetime', 'sent_to' => 'array', 'snapshot' => 'array'];
    }
}
