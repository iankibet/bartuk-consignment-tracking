<?php

namespace App\Models\Community;

use App\Models\User;
use App\Services\Community\Profiles;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user's membership in a space: active or pending approval, member or moderator. */
#[Table('community_space_members')]
#[Fillable(['space_id', 'user_id', 'status', 'role', 'joined_at'])]
class SpaceMember extends Model
{
    protected static function booted(): void
    {
        // Anyone inside a space must have a public alias to be shown by.
        static::created(fn (SpaceMember $membership) => Profiles::for($membership->user));
    }

    /** @return BelongsTo<Space, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }
}
