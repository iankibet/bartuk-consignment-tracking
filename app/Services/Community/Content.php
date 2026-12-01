<?php

namespace App\Services\Community;

use App\Models\Community\Answer;
use App\Models\Community\Comment;
use App\Models\Community\Post;
use App\Models\Community\Profile;
use App\Models\Community\Space;
use App\Models\Community\Tag;
use App\Models\User;
use App\Support\MailHtml;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Rules shared by every piece of community content: who may read, write, edit
 * and moderate it, rich-text cleaning, tags, and how authors are shown (alias).
 */
class Content
{
    public const MAX_TAGS = 5;

    /**
     * Sanitized HTML plus its plain text. Rejects bodies that are empty or too short once cleaned.
     *
     * @return array{body_html: string, body_text: string}
     */
    public static function clean(?string $html, string $field = 'body', int $min = 2): array
    {
        $clean = MailHtml::sanitize((string) $html);
        $text = MailHtml::toPlainText($clean);
        if (mb_strlen($text) < $min) {
            throw ValidationException::withMessages([$field => $min > 2
                ? "Write at least {$min} characters."
                : 'Write something first.']);
        }

        return ['body_html' => $clean, 'body_text' => $text];
    }

    /** Readers: members of the space, its moderators and staff. */
    public static function assertCanRead(User $user, Space $space): void
    {
        abort_unless(SpaceAccess::canView($user, $space), 403, 'Join this space to see its posts.');
    }

    /** Writers: active members (or moderators/staff) who are not under a posting restriction. */
    public static function assertCanContribute(User $user, Space $space): void
    {
        abort_unless(SpaceAccess::isMember($user, $space) || SpaceAccess::canModerate($user, $space), 403, 'Join this space to take part.');
        abort_if(! $space->isActive() && ! SpaceAccess::canModerate($user, $space), 403, 'This space is archived.');

        $profile = Profiles::for($user);
        if ($profile->isRestricted()) {
            abort(403, 'Your posting is paused until '.$profile->restricted_until->toFormattedDayDateString().'.');
        }
    }

    /** Locked posts accept no new answers or comments except from moderators. */
    public static function assertOpen(User $user, Post $post): void
    {
        abort_if($post->isLocked() && ! SpaceAccess::canModerate($user, $post->space), 403, 'This post is locked.');
    }

    /** Authors edit and delete their own content; moderators can edit or delete anything in their space. */
    public static function canEdit(User $user, Post|Answer|Comment $item, Space $space): bool
    {
        return $item->user_id === $user->id || SpaceAccess::canModerate($user, $space);
    }

    public static function assertCanEdit(User $user, Post|Answer|Comment $item, Space $space): void
    {
        abort_unless(self::canEdit($user, $item, $space), 403, 'You can only change your own posts.');
        if ($item->user_id === $user->id && ! SpaceAccess::canModerate($user, $space)) {
            abort_if(Profiles::for($user)->isRestricted(), 403, 'Your posting is paused.');
        }
    }

    /**
     * Replace a post's tags from free-text names (max five), creating new tags as needed.
     *
     * @param  array<int, string>|string|null  $names
     */
    public static function syncTags(Post $post, array|string|null $names): void
    {
        $names = collect(is_string($names) ? preg_split('/[,\n]+/', $names) : ($names ?? []))
            ->map(fn ($name) => Str::of((string) $name)->squish()->limit(40, '')->toString())
            ->filter()
            ->unique(fn ($name) => Str::slug($name))
            ->take(self::MAX_TAGS);

        $ids = $names->map(function (string $name) {
            $slug = Str::slug($name);
            if ($slug === '') {
                return null;
            }

            return Tag::query()->firstOrCreate(['slug' => $slug], ['name' => $name])->id;
        })->filter()->values();

        $previous = $post->tags()->pluck('community_tags.id');
        $post->tags()->sync($ids->all());

        $touched = $previous->merge($ids)->unique();
        Tag::query()->whereIn('id', $touched)->get()->each(fn (Tag $tag) => $tag->forceFill([
            'posts_count' => $tag->posts()->count(),
        ])->saveQuietly());
    }

    /**
     * Aliases for a set of user ids, created on demand so every author has one.
     *
     * @param  iterable<int>  $userIds
     * @return Collection<int, string>
     */
    public static function aliases(iterable $userIds): Collection
    {
        $ids = collect($userIds)->filter()->unique()->values();
        $aliases = Profile::query()->whereIn('user_id', $ids)->pluck('alias', 'user_id');
        foreach ($ids->diff($aliases->keys()) as $missing) {
            $user = User::query()->find($missing);
            if ($user) {
                $aliases[$missing] = Profiles::for($user)->alias;
            }
        }

        return $aliases;
    }
}
