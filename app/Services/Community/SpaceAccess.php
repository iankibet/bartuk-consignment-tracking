<?php

namespace App\Services\Community;

use App\Models\Community\Entitlement;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\User;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Single place that decides who may join, see and moderate a space.
 * Streams stay thin and call into this.
 */
class SpaceAccess
{
    /** Permission that lets staff moderate every space. */
    public const STAFF_PERMISSION = 'community_admin.members';

    public static function membership(User $user, Space $space): ?SpaceMember
    {
        return SpaceMember::query()->where('space_id', $space->id)->where('user_id', $user->id)->first();
    }

    public static function isMember(User $user, Space $space): bool
    {
        return self::membership($user, $space)?->status === 'active';
    }

    public static function isStaff(User $user): bool
    {
        return $user->isAllowedTo(self::STAFF_PERMISSION);
    }

    public static function canModerate(User $user, Space $space): bool
    {
        if (self::isStaff($user)) {
            return true;
        }
        $membership = self::membership($user, $space);

        return $membership?->status === 'active' && $membership->role === 'moderator';
    }

    /** Members, moderators and staff may read a space's inner content. */
    public static function canView(User $user, Space $space): bool
    {
        return self::isMember($user, $space) || self::isStaff($user);
    }

    /** @return Collection<int, string> "provider:key" strings the user holds */
    public static function entitlementKeys(User $user): Collection
    {
        return Entitlement::query()->active()->where('user_id', $user->id)->get()
            ->map(fn (Entitlement $e) => $e->qualifiedKey())->values();
    }

    public static function holdsEntitlement(User $user, Space $space): bool
    {
        $required = collect($space->entitlement_keys ?? []);

        return $required->isNotEmpty() && $required->intersect(self::entitlementKeys($user))->isNotEmpty();
    }

    /**
     * What the join button should do for this user.
     *
     * @return 'member'|'pending'|'join'|'request'|'locked'|'archived'
     */
    public static function joinState(User $user, Space $space, ?SpaceMember $membership = null, ?Collection $keys = null): string
    {
        $membership ??= self::membership($user, $space);
        if ($membership?->status === 'active') {
            return 'member';
        }
        if ($membership?->status === 'pending') {
            return 'pending';
        }
        if (! $space->isActive()) {
            return 'archived';
        }

        return match ($space->access) {
            'open' => 'join',
            'request' => 'request',
            'entitlement' => collect($space->entitlement_keys ?? [])
                ->intersect($keys ?? self::entitlementKeys($user))->isNotEmpty() ? 'join' : 'locked',
            default => 'locked',
        };
    }

    /**
     * Join (or ask to join) a space. Returns the resulting membership.
     *
     * @throws HttpException when the space can't be joined
     */
    public static function join(User $user, Space $space): SpaceMember
    {
        $state = self::joinState($user, $space);
        abort_if(in_array($state, ['locked', 'archived'], true), 403, $state === 'archived'
            ? 'This space is archived.'
            : 'You need access from a connected account to join this space.');

        if (in_array($state, ['member', 'pending'], true)) {
            return self::membership($user, $space);
        }

        Profiles::for($user);
        $membership = SpaceMember::query()->firstOrCreate(
            ['space_id' => $space->id, 'user_id' => $user->id],
            [
                'status' => $state === 'request' ? 'pending' : 'active',
                'role' => 'member',
                'joined_at' => $state === 'request' ? null : now(),
            ],
        );
        $space->refreshMembersCount();

        return $membership;
    }

    public static function leave(User $user, Space $space): void
    {
        SpaceMember::query()->where('space_id', $space->id)->where('user_id', $user->id)->delete();
        $space->refreshMembersCount();
    }

    public static function approve(SpaceMember $membership): SpaceMember
    {
        $membership->update(['status' => 'active', 'joined_at' => $membership->joined_at ?? now()]);
        $membership->space->refreshMembersCount();

        return $membership;
    }
}
