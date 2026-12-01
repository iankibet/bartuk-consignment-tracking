<?php

namespace App\Models\Community;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Links a local user to an account in an external system (SSO provider).
 * Populated by provider integrations; unused until the first one ships.
 */
#[Table('community_identities')]
#[Fillable(['user_id', 'provider', 'subject', 'last_login_at'])]
class Identity extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['last_login_at' => 'datetime'];
    }
}
