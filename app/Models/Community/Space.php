<?php

namespace App\Models\Community;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place where members gather. `access` decides who may join:
 * open (anyone signed in), request (a moderator approves) or
 * entitlement (an external provider grants one of `entitlement_keys`).
 * `visibility` decides who may read it: members, or the public (read-only).
 */
#[Table('community_spaces')]
#[Fillable(['name', 'slug', 'description', 'access', 'visibility', 'entitlement_keys', 'status', 'position', 'created_by'])]
class Space extends Model
{
    public const ACCESS = ['open', 'request', 'entitlement'];

    public const STATUSES = ['active', 'archived'];

    public const VISIBILITIES = ['members', 'public'];

    /** @return HasMany<SpaceMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(SpaceMember::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Readable by visitors who aren't signed in. Connected-access spaces never are. */
    public function isPublic(): bool
    {
        return $this->visibility === 'public' && $this->access !== 'entitlement' && $this->isActive();
    }

    /** Recount active members; called after any membership change. */
    public function refreshMembersCount(): void
    {
        $this->forceFill([
            'members_count' => $this->memberships()->where('status', 'active')->count(),
        ])->saveQuietly();
    }

    protected function casts(): array
    {
        return ['entitlement_keys' => 'array', 'position' => 'integer', 'members_count' => 'integer'];
    }
}
