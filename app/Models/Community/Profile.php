<?php

namespace App\Models\Community;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's public community identity. The alias is what other members see;
 * the real name stays on the user and is only shown to moderators.
 */
#[Table('community_profiles')]
#[Fillable(['user_id', 'alias', 'bio', 'restricted_until', 'restriction_reason'])]
class Profile extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRestricted(): bool
    {
        return $this->restricted_until !== null && $this->restricted_until->isFuture();
    }

    protected function casts(): array
    {
        return ['restricted_until' => 'datetime'];
    }
}
