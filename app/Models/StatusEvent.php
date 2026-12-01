<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One change on a BL or container: status, location or a tracked date.
 * occurred_at is when it happened on the ground, not when it was typed in.
 */
#[Fillable(['field', 'from_value', 'to_value', 'occurred_at', 'recorded_by', 'remarks'])]
class StatusEvent extends Model
{
    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}
