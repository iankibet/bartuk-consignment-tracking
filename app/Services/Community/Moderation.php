<?php

namespace App\Services\Community;

use App\Models\Community\Answer;
use App\Models\Community\Comment;
use App\Models\Community\ModerationAction;
use App\Models\Community\Post;
use App\Models\Community\Profile;
use App\Models\Community\Report;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hiding and restoring content, member reports and posting restrictions.
 * Every moderator decision is written to community_moderation_actions.
 */
class Moderation
{
    /** Distinct open reports that hide an item until a moderator reviews it. */
    public const AUTO_HIDE_REPORTS = 3;

    public const RESTRICTION_DAYS = [1, 3, 7, 30];

    /**
     * Resolve a report target to the item, its post and its space.
     *
     * @return array{0: Post|Answer|Comment, 1: Post, 2: Space}
     */
    public static function target(string $type, int $id): array
    {
        $item = match ($type) {
            'post' => Post::query()->findOrFail($id),
            'answer' => Answer::query()->findOrFail($id),
            'comment' => Comment::query()->findOrFail($id),
            default => abort(422, 'Unknown item.'),
        };
        $post = $item instanceof Post ? $item : Post::query()->findOrFail($item->post_id);

        return [$item, $post, $post->space];
    }

    public static function typeOf(Post|Answer|Comment $item): string
    {
        return match (true) {
            $item instanceof Post => 'post',
            $item instanceof Answer => 'answer',
            default => 'comment',
        };
    }

    public static function assertCanModerate(User $user, Space $space): void
    {
        abort_unless(SpaceAccess::canModerate($user, $space), 403, 'Only moderators of this space can do that.');
    }

    /** File (or update) a member's report; enough distinct reports hide the item pending review. */
    public static function report(User $reporter, string $type, int $id, string $reason, ?string $note): Report
    {
        [$item, $post, $space] = self::target($type, $id);
        Content::assertCanRead($reporter, $space);
        abort_if($item->user_id === $reporter->id, 422, 'You can’t report your own post.');

        $report = Report::query()->updateOrCreate(
            ['user_id' => $reporter->id, 'reportable_type' => $type, 'reportable_id' => $item->id],
            ['post_id' => $post->id, 'space_id' => $space->id, 'reason' => $reason, 'note' => $note,
                'status' => 'open', 'resolution' => null, 'resolved_by' => null, 'resolved_at' => null],
        );

        $open = self::openReports($type, $item->id)->count();
        if ($open === 1 && $report->wasRecentlyCreated) {
            foreach (self::moderatorsOf($space) as $moderator) {
                Notifier::send('community_report_received', $moderator, [
                    'space' => $space->name, 'reason' => Report::REASONS[$reason], 'post_id' => $post->id,
                ]);
            }
        }
        if ($open >= self::AUTO_HIDE_REPORTS && ! $item->isHidden()) {
            self::hide(null, $item, 'Hidden automatically after several reports, waiting for a moderator.', notify: false);
        }

        return $report;
    }

    /** Hide an item from members (its author and moderators still see it). A null actor is the system. */
    public static function hide(?User $actor, Post|Answer|Comment $item, ?string $reason, bool $notify = true): void
    {
        [, $post, $space] = self::target(self::typeOf($item), $item->id);
        $reason = filled($reason) ? Str::limit(trim($reason), 200, '') : null;

        DB::transaction(function () use ($actor, $item, $post, $space, $reason) {
            $item->forceFill(['hidden_at' => now(), 'hidden_reason' => $reason])->saveQuietly();
            if (! $item instanceof Post) {
                $post->refreshCounts();
            }
            self::log($actor, 'hidden', self::typeOf($item), $item->id, $space, $item->user_id, $reason);
        });

        if ($notify && $actor && $item->user_id !== $actor->id) {
            Notifier::send('community_content_hidden', User::query()->find($item->user_id), [
                'kind' => self::typeOf($item), 'reason' => $reason ?? 'It didn’t fit the community guidelines.', 'post_id' => $post->id,
            ]);
        }
        Live::thread($post, 'moderation');
    }

    public static function restore(User $actor, Post|Answer|Comment $item): void
    {
        [, $post, $space] = self::target(self::typeOf($item), $item->id);

        DB::transaction(function () use ($actor, $item, $post, $space) {
            $item->forceFill(['hidden_at' => null, 'hidden_reason' => null])->saveQuietly();
            if (! $item instanceof Post) {
                $post->refreshCounts();
            }
            // Restoring is the moderator's verdict on any reports still open.
            self::openReports(self::typeOf($item), $item->id)->update([
                'status' => 'resolved', 'resolution' => 'dismissed', 'resolved_by' => $actor->id, 'resolved_at' => now(),
            ]);
            self::log($actor, 'restored', self::typeOf($item), $item->id, $space, $item->user_id);
        });
        Live::thread($post, 'moderation');
    }

    /** Close every open report on the item a report points at: hide it, or dismiss the reports. */
    public static function resolve(User $actor, Report $report, string $resolution, ?string $note): int
    {
        [$item, , $space] = self::target($report->reportable_type, $report->reportable_id);
        self::assertCanModerate($actor, $space);

        if ($resolution === 'hidden' && ! $item->isHidden()) {
            self::hide($actor, $item, $note ?: Report::REASONS[$report->reason]);
        }

        $closed = self::openReports($report->reportable_type, $report->reportable_id)->update([
            'status' => 'resolved', 'resolution' => $resolution, 'resolved_by' => $actor->id, 'resolved_at' => now(),
        ]);
        if ($resolution === 'dismissed') {
            self::log($actor, 'reports_dismissed', $report->reportable_type, $report->reportable_id, $space, $item->user_id, $note);
            // An auto-hidden item comes back when a moderator decides the reports were wrong.
            if ($item->isHidden() && self::wasAutoHidden($report)) {
                self::restore($actor, $item);
            }
        }

        return $closed;
    }

    /** Pause someone's posting everywhere for a number of days. */
    public static function restrict(User $actor, Profile $profile, int $days, string $reason): void
    {
        abort_unless(in_array($days, self::RESTRICTION_DAYS, true), 422, 'Pick a listed length.');
        $until = now()->addDays($days);
        $profile->update(['restricted_until' => $until, 'restriction_reason' => Str::limit($reason, 255, '')]);
        self::log($actor, 'restricted', 'member', $profile->id, null, $profile->user_id, $reason, ['days' => $days]);

        Notifier::send('community_posting_paused', $profile->user, [
            'until' => $until->toFormattedDayDateString(), 'reason' => $reason,
        ]);
    }

    public static function lift(User $actor, Profile $profile): void
    {
        $profile->update(['restricted_until' => null, 'restriction_reason' => null]);
        self::log($actor, 'restriction_lifted', 'member', $profile->id, null, $profile->user_id);
    }

    /** @param  array<string, mixed>|null  $meta */
    public static function log(?User $actor, string $action, string $targetType, int $targetId, ?Space $space, ?int $subjectUserId, ?string $reason = null, ?array $meta = null): ModerationAction
    {
        return ModerationAction::query()->create([
            'actor_id' => $actor?->id, 'action' => $action, 'target_type' => $targetType, 'target_id' => $targetId,
            'space_id' => $space?->id, 'subject_user_id' => $subjectUserId, 'reason' => $reason, 'meta' => $meta,
        ]);
    }

    /** @return Builder<Report> */
    private static function openReports(string $type, int $id)
    {
        return Report::query()->where('reportable_type', $type)->where('reportable_id', $id)->where('status', 'open');
    }

    private static function wasAutoHidden(Report $report): bool
    {
        $last = ModerationAction::query()->where('target_type', $report->reportable_type)
            ->where('target_id', $report->reportable_id)->whereIn('action', ['hidden', 'restored'])->latest('id')->first();

        return $last?->action === 'hidden' && $last->actor_id === null;
    }

    /** @return Collection<int, User> */
    private static function moderatorsOf(Space $space)
    {
        return User::query()->whereIn('id', SpaceMember::query()->where('space_id', $space->id)
            ->where('status', 'active')->where('role', 'moderator')->select('user_id'))->get();
    }
}
