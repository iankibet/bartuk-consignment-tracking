<?php

namespace App\Streams\Admin;

use App\Models\Community\ModerationAction;
use App\Models\Community\Profile;
use App\Services\Community\Content;
use App\Services\Community\Moderation;
use Iankibet\Shbackend\App\Repositories\SearchRepo;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Staff moderation across the whole community: posting restrictions, the
 * audit trail, and (audited) lookup of the real person behind an alias (D03).
 */
#[Permission('community_admin')]
class CommunityModerationStream extends Stream
{
    /** Community members by alias, with restriction state and report history. */
    #[Permission('community_admin.moderation.members')]
    public function members(): Response
    {
        $query = Profile::query()->select([
            'community_profiles.id', 'community_profiles.alias', 'community_profiles.restricted_until',
            'community_profiles.restriction_reason', 'community_profiles.created_at',
        ])->selectSub(
            'select count(*) from community_moderation_actions where community_moderation_actions.subject_user_id = community_profiles.user_id and action = \'hidden\'',
            'hidden_count',
        );
        if (request()->input('status') === 'restricted') {
            $query->where('restricted_until', '>', now());
        }
        $query->orderByDesc('community_profiles.restricted_until')->orderBy('alias');

        return SearchRepo::of($query, 'community_profiles', ['community_profiles.alias'])
            ->addColumn('restricted', fn (Profile $p) => $p->isRestricted())
            ->response();
    }

    /** @return array{status: string, message: string} */
    #[Permission('community_admin.moderation.restrict')]
    public function restrict(?int $id = null): array
    {
        $data = Validator::validate(request()->all(), [
            'days' => ['required', 'integer', Rule::in(Moderation::RESTRICTION_DAYS)],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], ['reason.required' => 'Tell them why. They will see this.']);
        $profile = Profile::query()->with('user')->findOrFail($id ?? request()->integer('id'));
        Moderation::restrict(request()->user(), $profile, (int) $data['days'], $data['reason']);

        return ['status' => 'success', 'message' => "@{$profile->alias} can’t post for {$data['days']} ".str('day')->plural((int) $data['days'])];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community_admin.moderation.restrict')]
    public function lift(?int $id = null): array
    {
        $profile = Profile::query()->findOrFail($id ?? request()->integer('id'));
        Moderation::lift(request()->user(), $profile);

        return ['status' => 'success', 'message' => "@{$profile->alias} can post again"];
    }

    /**
     * The real account behind an alias. Every lookup is written to the audit trail.
     *
     * @return array{status: string, person: array{name: string, email: string}}
     */
    #[Permission('community_admin.moderation.reveal')]
    public function reveal(?int $id = null): array
    {
        $profile = Profile::query()->with('user')->findOrFail($id ?? request()->integer('id'));
        Moderation::log(request()->user(), 'identity_revealed', 'member', $profile->id, null, $profile->user_id);

        return ['status' => 'success', 'person' => ['name' => $profile->user->name, 'email' => $profile->user->email]];
    }

    /** Every moderator action, newest first. Actors are staff-visible by name. */
    #[Permission('community_admin.moderation.audit')]
    public function audit(): Response
    {
        $query = ModerationAction::query()
            ->leftJoin('users as actors', 'actors.id', '=', 'community_moderation_actions.actor_id')
            ->leftJoin('community_spaces', 'community_spaces.id', '=', 'community_moderation_actions.space_id')
            ->select([
                'community_moderation_actions.id', 'community_moderation_actions.action', 'community_moderation_actions.target_type',
                'community_moderation_actions.target_id', 'community_moderation_actions.subject_user_id',
                'community_moderation_actions.reason', 'community_moderation_actions.meta', 'community_moderation_actions.created_at',
                'actors.name as actor_name', 'community_spaces.name as space_name',
            ])
            ->orderByDesc('community_moderation_actions.id');
        // 'kind', not 'action': Streamline already uses 'action' for the method name.
        if (filled(request()->input('kind'))) {
            $query->where('community_moderation_actions.action', request()->input('kind'));
        }

        $aliases = collect();

        return SearchRepo::of($query, 'community_moderation_actions', ['actors.name', 'community_moderation_actions.reason', 'community_spaces.name'])
            ->addColumn('subject', function (ModerationAction $a) use (&$aliases) {
                if (! $a->subject_user_id) {
                    return null;
                }
                if (! $aliases->has($a->subject_user_id)) {
                    $aliases = $aliases->union(Content::aliases([$a->subject_user_id]));
                }

                return $aliases[$a->subject_user_id] ?? null;
            })
            ->response();
    }
}
