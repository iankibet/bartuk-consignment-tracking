<?php

namespace App\Services\Community;

use App\Models\Community\Follow;
use App\Models\Community\Post;
use App\Models\User;
use App\Services\Notifier;

/**
 * Following a post is what earns notifications about it. Authors, repliers
 * and commenters follow automatically; anyone who can read a post may follow
 * or unfollow it.
 */
class Following
{
    public static function follow(User $user, Post|int $post): void
    {
        Follow::query()->firstOrCreate(['user_id' => $user->id, 'post_id' => $post instanceof Post ? $post->id : $post]);
    }

    public static function unfollow(User $user, Post $post): void
    {
        Follow::query()->where('user_id', $user->id)->where('post_id', $post->id)->delete();
    }

    public static function isFollowing(User $user, Post $post): bool
    {
        return Follow::query()->where('user_id', $user->id)->where('post_id', $post->id)->exists();
    }

    /**
     * Tell a thread's followers (never the actor) that something happened.
     * $direct is the one follower this is personally about (the post author
     * for a reply, the answer's author for a comment): they get $directSlug,
     * everyone else gets the generic thread notice.
     *
     * @param  array<string, mixed>  $placeholders  alias, title, action, post_id
     */
    public static function notify(Post $post, User $actor, ?int $direct, string $directSlug, array $placeholders): void
    {
        $followers = User::query()->whereIn('id', Follow::query()->where('post_id', $post->id)
            ->where('user_id', '!=', $actor->id)->select('user_id'))->get();
        if ($followers->isEmpty()) {
            return;
        }
        // Hidden posts only reach their author and the space's moderators.
        if ($post->isHidden()) {
            $followers = $followers->filter(fn (User $u) => $u->id === $post->user_id || SpaceAccess::canModerate($u, $post->space));
        }

        [$personal, $others] = $followers->partition(fn (User $u) => $u->id === $direct);
        if ($personal->isNotEmpty()) {
            Notifier::send($directSlug, $personal->first(), $placeholders);
        }
        if ($others->isNotEmpty()) {
            Notifier::send('community_thread_activity', $others->values(), $placeholders);
        }
    }
}
