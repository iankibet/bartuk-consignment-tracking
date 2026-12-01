<?php

namespace App\Streams\Community;

use App\Models\Community\Profile;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\User;
use App\Services\Community\SpaceAccess;
use App\Services\Notifier;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;

/**
 * Member-facing spaces: browse the directory, open a space, join or leave it,
 * and see who else is in it (by alias only).
 */
#[Permission('community')]
class SpacesStream extends Stream
{
    /**
     * Every active space plus the archived ones the user still belongs to.
     * A small, curated set shown as cards, so it is a plain list, not a table.
     *
     * @return array{status: string, spaces: array<int, array<string, mixed>>}
     */
    #[Permission('community.spaces')]
    public function directory(): array
    {
        $user = $this->user();
        $memberships = SpaceMember::query()->where('user_id', $user->id)->get()->keyBy('space_id');
        $keys = SpaceAccess::entitlementKeys($user);

        $spaces = Space::query()
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $memberships->keys()))
            ->orderBy('position')->orderBy('name')
            ->get()
            ->map(fn (Space $space) => $this->summary($space, SpaceAccess::joinState($user, $space, $memberships->get($space->id), $keys)))
            ->values()->all();

        return ['status' => 'success', 'spaces' => $spaces];
    }

    /** @return array{status: string, space: array<string, mixed>} */
    #[Permission('community.spaces')]
    public function get(string $slug): array
    {
        $user = $this->user();
        $space = Space::query()->where('slug', $slug)->firstOrFail();
        $state = SpaceAccess::joinState($user, $space);
        abort_if(! $space->isActive() && $state !== 'member' && ! SpaceAccess::isStaff($user), 404);

        $moderators = SpaceMember::query()
            ->where('space_id', $space->id)->where('status', 'active')->where('role', 'moderator')
            ->join('community_profiles', 'community_profiles.user_id', '=', 'community_space_members.user_id')
            ->orderBy('community_profiles.alias')
            ->pluck('community_profiles.alias')->all();

        return ['status' => 'success', 'space' => [
            ...$this->summary($space, $state),
            'can_view' => SpaceAccess::canView($user, $space),
            'can_moderate' => SpaceAccess::canModerate($user, $space),
            'moderators' => $moderators,
        ]];
    }

    /** @return array{status: string, message: string, join_state: string} */
    #[Permission('community.spaces')]
    public function join(?int $id = null): array
    {
        $user = $this->user();
        $space = Space::query()->findOrFail($id ?? request()->integer('id'));
        $membership = SpaceAccess::join($user, $space);

        if ($membership->wasRecentlyCreated) {
            ShRepository::storeLog(
                $membership->status === 'pending' ? 'community_join_requested' : 'community_joined',
                ($membership->status === 'pending' ? 'Asked to join ' : 'Joined ').$space->name,
                $space,
            );
            if ($membership->status === 'pending') {
                $this->notifyModerators($space, $user);
            }
        }

        return [
            'status' => 'success',
            'message' => $membership->status === 'pending'
                ? 'Request sent. A moderator will review it.'
                : "Welcome to {$space->name}!",
            'join_state' => SpaceAccess::joinState($user, $space, $membership),
        ];
    }

    /** @return array{status: string, message: string, join_state: string} */
    #[Permission('community.spaces')]
    public function leave(?int $id = null): array
    {
        $user = $this->user();
        $space = Space::query()->findOrFail($id ?? request()->integer('id'));
        $wasPending = SpaceAccess::membership($user, $space)?->status === 'pending';
        SpaceAccess::leave($user, $space);
        ShRepository::storeLog('community_left', ($wasPending ? 'Withdrew request for ' : 'Left ').$space->name, $space);

        return [
            'status' => 'success',
            'message' => $wasPending ? 'Request withdrawn.' : "You left {$space->name}.",
            'join_state' => SpaceAccess::joinState($user, $space->fresh(), null),
        ];
    }

    /** Active members of a space, by alias. Only visible to people inside it. */
    #[Permission('community.spaces')]
    public function members(int $spaceId): Response
    {
        $space = Space::query()->findOrFail($spaceId);
        abort_unless(SpaceAccess::canView($this->user(), $space), 403);

        return SpaceMember::query()
            ->where('community_space_members.space_id', $space->id)
            ->where('community_space_members.status', 'active')
            ->join('community_profiles', 'community_profiles.user_id', '=', 'community_space_members.user_id')
            ->select([
                'community_space_members.id', 'community_profiles.alias', 'community_profiles.bio',
                'community_space_members.role', 'community_space_members.joined_at',
            ])
            ->tableResponse(['community_profiles.alias']);
    }

    /** @return array<string, mixed> */
    private function summary(Space $space, string $joinState): array
    {
        return [
            'id' => $space->id,
            'name' => $space->name,
            'slug' => $space->slug,
            'description' => $space->description,
            'access' => $space->access,
            'status' => $space->status,
            'members_count' => $space->members_count,
            'join_state' => $joinState,
        ];
    }

    private function notifyModerators(Space $space, User $requester): void
    {
        $moderators = User::query()->whereIn('id', SpaceMember::query()
            ->where('space_id', $space->id)->where('status', 'active')->where('role', 'moderator')
            ->select('user_id'))->get();
        if ($moderators->isEmpty()) {
            return;
        }
        $alias = Profile::query()->where('user_id', $requester->id)->value('alias');
        Notifier::send('community_join_requested', $moderators, [
            'alias' => $alias,
            'space' => $space->name,
            'slug' => $space->slug,
        ]);
    }

    private function user(): User
    {
        return request()->user();
    }
}
