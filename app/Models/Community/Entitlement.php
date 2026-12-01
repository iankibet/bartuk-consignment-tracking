<?php

namespace App\Models\Community;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Access an external provider grants a user, e.g. provider "prepsaret" with
 * key "course:5500". Spaces with `entitlement` access match on "provider:key".
 */
#[Table('community_entitlements')]
#[Fillable(['user_id', 'provider', 'key', 'granted_at', 'revoked_at'])]
class Entitlement extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<Entitlement>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }

    public function qualifiedKey(): string
    {
        return $this->provider.':'.$this->key;
    }

    protected function casts(): array
    {
        return ['granted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
