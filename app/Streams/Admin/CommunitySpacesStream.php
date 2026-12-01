<?php

namespace App\Streams\Admin;

use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Services\Community\SpaceAccess;
use App\Services\Notifier;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Staff management of community spaces and their members. */
#[Permission('community_admin')]
class CommunitySpacesStream extends Stream
{
    public ?Space $space = null;

    public function __construct(?int $spaceId = null)
    {
        if ($spaceId) {
            $this->space = Space::query()->findOrFail($spaceId);
        }
    }

    #[Permission('community_admin.spaces.list')]
    public function list(): Response
    {
        $query = Space::query()->select([
            'id', 'name', 'slug', 'description', 'access', 'visibility', 'entitlement_keys', 'status', 'members_count', 'position', 'created_at',
        ]);
        if (in_array(request()->input('status'), Space::STATUSES, true)) {
            $query->where('status', request()->input('status'));
        }

        return $query->tableResponse(['name', 'slug']);
    }

    /** @return array{status: string, space: Space} */
    #[Permission('community_admin.spaces.create')]
    public function create(): array
    {
        return $this->persist(new Space(['created_by' => request()->user()->id]));
    }

    /** @return array{status: string, space: Space} */
    #[Permission('community_admin.spaces.update')]
    public function update(?int $id = null): array
    {
        return $this->persist(Space::query()->findOrFail($id ?? request()->integer('id')));
    }

    #[Permission('community_admin.members.list')]
    public function members(int $spaceId): Response
    {
        $query = SpaceMember::query()
            ->where('community_space_members.space_id', $spaceId)
            ->join('users', 'users.id', '=', 'community_space_members.user_id')
            ->leftJoin('community_profiles', 'community_profiles.user_id', '=', 'community_space_members.user_id')
            ->select([
                'community_space_members.id', 'community_space_members.status', 'community_space_members.role',
                'community_space_members.joined_at', 'community_space_members.created_at',
                'users.name', 'users.email', 'community_profiles.alias',
            ]);
        if (in_array(request()->input('status'), ['active', 'pending'], true)) {
            $query->where('community_space_members.status', request()->input('status'));
        }

        return $query->tableResponse(['users.name', 'users.email', 'community_profiles.alias']);
    }

    /** @return array{status: string, message: string} */
    #[Permission('community_admin.members.manage')]
    public function approveMember(?int $id = null): array
    {
        $membership = SpaceMember::query()->with(['space', 'user'])->findOrFail($id ?? request()->integer('id'));
        abort_unless($membership->status === 'pending', 422, 'This member is already approved.');

        SpaceAccess::approve($membership);
        ShRepository::storeLog('community_member_approved', "Approved {$membership->user->name} for {$membership->space->name}", $membership->space);
        Notifier::send('community_join_approved', $membership->user, [
            'name' => $membership->user->name,
            'space' => $membership->space->name,
            'slug' => $membership->space->slug,
        ]);

        return ['status' => 'success', 'message' => 'Member approved'];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community_admin.members.manage')]
    public function removeMember(?int $id = null): array
    {
        $membership = SpaceMember::query()->with(['space', 'user'])->findOrFail($id ?? request()->integer('id'));
        $verb = $membership->status === 'pending' ? 'Declined' : 'Removed';

        $membership->delete();
        $membership->space->refreshMembersCount();
        ShRepository::storeLog('community_member_removed', "{$verb} {$membership->user->name} from {$membership->space->name}", $membership->space);

        return ['status' => 'success', 'message' => "{$verb} {$membership->user->name}"];
    }

    /** Promote a member to moderator or demote back to member. */
    #[Permission('community_admin.members.manage')]
    public function toggleModerator(?int $id = null): array
    {
        $membership = SpaceMember::query()->with(['space', 'user'])->findOrFail($id ?? request()->integer('id'));
        abort_unless($membership->status === 'active', 422, 'Approve this member first.');

        $role = $membership->role === 'moderator' ? 'member' : 'moderator';
        $membership->update(['role' => $role]);
        ShRepository::storeLog('community_member_role_changed', "Made {$membership->user->name} a {$role} of {$membership->space->name}", $membership->space);

        return ['status' => 'success', 'message' => $role === 'moderator'
            ? "{$membership->user->name} is now a moderator"
            : "{$membership->user->name} is no longer a moderator"];
    }

    /** @return array{status: string, space: Space} */
    private function persist(Space $space): array
    {
        // The form sends entitlement keys as one per line.
        if (is_string(request()->input('entitlement_keys'))) {
            request()->merge(['entitlement_keys' => collect(preg_split('/[\r\n,]+/', request()->input('entitlement_keys')))
                ->map(fn ($key) => trim($key))->filter()->unique()->values()->all()]);
        }
        if (! filled(request()->input('slug')) && filled(request()->input('name'))) {
            request()->merge(['slug' => $space->slug ?? $this->uniqueSlug((string) request()->input('name'))]);
        }

        if (! filled(request()->input('visibility'))) {
            request()->merge(['visibility' => $space->visibility ?? 'members']);
        }

        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:140', 'alpha_dash:ascii', Rule::unique('community_spaces', 'slug')->ignore($space->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'access' => ['required', Rule::in(Space::ACCESS)],
            'visibility' => ['sometimes', Rule::in(Space::VISIBILITIES), function ($attribute, $value, $fail) {
                if ($value === 'public' && request()->input('access') === 'entitlement') {
                    $fail('Connected-access spaces can’t be public: their content belongs to people with access.');
                }
            }],
            'entitlement_keys' => ['nullable', 'array', 'required_if:access,entitlement'],
            'entitlement_keys.*' => ['string', 'max:191', 'regex:/^[a-z0-9_-]+:.+$/i'],
            'status' => ['sometimes', Rule::in(Space::STATUSES)],
            'position' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ], [
            'entitlement_keys.required_if' => 'Add at least one access key, e.g. prepsaret:course:5500.',
            'entitlement_keys.*.regex' => 'Each key looks like provider:key, e.g. prepsaret:course:5500.',
        ]);
        $data['slug'] = Str::lower($data['slug']);
        $data['position'] ??= 0;

        $space->fill($data)->save();
        ShRepository::storeLog(
            $space->wasRecentlyCreated ? 'community_space_created' : 'community_space_updated',
            ($space->wasRecentlyCreated ? 'Created' : 'Updated')." space {$space->name}",
            $space,
        );

        return ['status' => 'success', 'space' => $space->fresh()];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'space';
        $slug = $base;
        for ($i = 2; Space::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
