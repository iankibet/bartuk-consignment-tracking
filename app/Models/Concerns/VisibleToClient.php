<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Row-level visibility for client logins.
 *
 * Back-office users (admin, staff) see every row. A `client` user sees only
 * rows of their own client, and nothing if their account has no client yet.
 * Use it on every model that belongs to a client (BLs, containers via BL, ...):
 *
 *     Bl::query()->visibleTo($user)->...
 *
 * The model's client foreign key defaults to `client_id`; override
 * clientKeyColumn() when it differs (Client itself uses `id`). A model
 * without its own client key (Container) names the relation that leads to
 * one in clientRelation(), and is scoped through it.
 */
trait VisibleToClient
{
    /** @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if (! $user) {
            $query->whereRaw('1 = 0');

            return;
        }

        if (! $user->isClient()) {
            return;
        }

        if ($relation = $this->clientRelation()) {
            $query->whereHas($relation, fn (Builder $parent) => $parent->visibleTo($user));

            return;
        }

        $column = $query->qualifyColumn($this->clientKeyColumn());

        $user->client_id
            ? $query->where($column, $user->client_id)
            : $query->whereRaw('1 = 0');
    }

    public function clientKeyColumn(): string
    {
        return 'client_id';
    }

    /** Relation to a model that is itself VisibleToClient, or null. */
    public function clientRelation(): ?string
    {
        return null;
    }
}
