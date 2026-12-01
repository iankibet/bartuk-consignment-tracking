<?php

namespace App\Streams\Community;

use App\Models\Community\Answer;
use App\Models\Community\Comment;
use App\Models\Community\Post;
use App\Models\Community\Report;
use App\Models\Community\SpaceMember;
use App\Models\User;
use App\Services\Community\Content;
use App\Services\Community\Moderation;
use App\Services\Community\SpaceAccess;
use Iankibet\Shbackend\App\Repositories\SearchRepo;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Space moderators (and staff) review reports and hide or restore content
 * in the spaces they moderate. Restrictions are staff-only (Admin stream).
 */
#[Permission('community')]
class ModerationStream extends Stream
{
    /** Does this user moderate anything? Drives the "Reports" link. */
    #[Permission('community.moderation')]
    public function summary(): array
    {
        $user = $this->user();
        $spaceIds = $this->moderatedSpaceIds($user);

        return [
            'status' => 'success',
            'moderates' => $spaceIds === null || $spaceIds->isNotEmpty(),
            'open' => Report::query()->where('status', 'open')
                ->when($spaceIds !== null, fn ($q) => $q->whereIn('space_id', $spaceIds))
                ->distinct()->count('reportable_id'),
        ];
    }

    /** Reports in the spaces this user moderates; open first. */
    #[Permission('community.moderation')]
    public function queue(): Response
    {
        $user = $this->user();
        $spaceIds = $this->moderatedSpaceIds($user);
        abort_if($spaceIds !== null && $spaceIds->isEmpty(), 403, 'You don’t moderate any spaces.');

        $query = Report::query()
            ->join('community_spaces', 'community_spaces.id', '=', 'community_reports.space_id')
            ->leftJoin('community_posts', 'community_posts.id', '=', 'community_reports.post_id')
            ->when($spaceIds !== null, fn ($q) => $q->whereIn('community_reports.space_id', $spaceIds))
            ->select([
                'community_reports.id', 'community_reports.reportable_type', 'community_reports.reportable_id',
                'community_reports.post_id', 'community_reports.reason', 'community_reports.note',
                'community_reports.status', 'community_reports.resolution', 'community_reports.created_at',
                'community_reports.user_id', 'community_spaces.name as space_name', 'community_posts.title as post_title',
            ]);
        $status = request()->input('status', 'open');
        if (in_array($status, ['open', 'resolved'], true)) {
            $query->where('community_reports.status', $status);
        }
        $query->orderByDesc('community_reports.created_at');

        $aliases = collect();

        return SearchRepo::of($query, 'community_reports', ['community_reports.note', 'community_posts.title', 'community_spaces.name'])
            ->addColumn('reason_label', fn (Report $r) => Report::REASONS[$r->reason] ?? $r->reason)
            ->addColumn('item', function (Report $r) use (&$aliases) {
                $item = match ($r->reportable_type) {
                    'post' => Post::withTrashed()->find($r->reportable_id),
                    'answer' => Answer::withTrashed()->find($r->reportable_id),
                    default => Comment::withTrashed()->find($r->reportable_id),
                };
                if (! $item) {
                    return null;
                }
                $aliases = $aliases->union(Content::aliases([$item->user_id, $r->user_id]));

                return [
                    'excerpt' => Str::limit($item instanceof Comment ? $item->body : $item->body_text, 180),
                    'author' => $aliases[$item->user_id] ?? 'member',
                    'hidden' => $item->isHidden(),
                    'deleted' => $item->trashed(),
                    'reports' => Report::query()->where('reportable_type', $r->reportable_type)
                        ->where('reportable_id', $r->reportable_id)->where('status', 'open')->count(),
                ];
            })
            ->addColumn('reporter', fn (Report $r) => $aliases[$r->user_id] ?? 'member')
            ->response();
    }

    /** Hide the reported item, or dismiss its reports. Closes every open report on that item. */
    #[Permission('community.moderation')]
    public function resolve(?int $id = null): array
    {
        $data = Validator::validate(request()->all(), [
            'resolution' => ['required', Rule::in(['hidden', 'dismissed'])],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $report = Report::query()->findOrFail($id ?? request()->integer('id'));
        $closed = Moderation::resolve($this->user(), $report, $data['resolution'], $data['note'] ?? null);

        return ['status' => 'success', 'message' => $data['resolution'] === 'hidden'
            ? 'Hidden. '.Str::plural('report', $closed, true).' closed.'
            : Str::plural('report', $closed, true).' dismissed.'];
    }

    /** Hide a post, answer or comment directly from the thread. */
    #[Permission('community.moderation')]
    public function hide(): array
    {
        $data = Validator::validate(request()->all(), [
            'target_type' => ['required', Rule::in(Report::TARGETS)],
            'target_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        [$item, , $space] = Moderation::target($data['target_type'], (int) $data['target_id']);
        Moderation::assertCanModerate($this->user(), $space);
        abort_if($item->isHidden(), 422, 'Already hidden.');
        Moderation::hide($this->user(), $item, $data['reason'] ?? null);

        return ['status' => 'success', 'message' => 'Hidden from members'];
    }

    #[Permission('community.moderation')]
    public function restore(): array
    {
        $data = Validator::validate(request()->all(), [
            'target_type' => ['required', Rule::in(Report::TARGETS)],
            'target_id' => ['required', 'integer'],
        ]);
        [$item, , $space] = Moderation::target($data['target_type'], (int) $data['target_id']);
        Moderation::assertCanModerate($this->user(), $space);
        abort_unless($item->isHidden(), 422, 'It isn’t hidden.');
        Moderation::restore($this->user(), $item);

        return ['status' => 'success', 'message' => 'Visible again'];
    }

    /** @return Collection<int, int>|null null means every space (staff) */
    private function moderatedSpaceIds(User $user)
    {
        if (SpaceAccess::isStaff($user)) {
            return null;
        }

        return SpaceMember::query()->where('user_id', $user->id)->where('status', 'active')
            ->where('role', 'moderator')->pluck('space_id');
    }

    private function user(): User
    {
        return request()->user();
    }
}
