<?php

namespace App\Models\Community\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Content a moderator can hide (reversibly) instead of deleting.
 * Hidden items stay visible to their author and to moderators.
 */
trait Hideable
{
    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /** @param  Builder<static>  $query */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('hidden_at'));
    }
}
