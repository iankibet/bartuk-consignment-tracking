<?php

namespace App\Services\Community;

use App\Events\Community\ThreadUpdated;
use App\Models\Community\Post;

/**
 * Realtime hints for open post pages (D02: live replies). Broadcasting is
 * best-effort: a write never fails because the socket server is down.
 */
class Live
{
    public static function thread(Post|int $post, string $change): void
    {
        $id = $post instanceof Post ? $post->id : $post;
        // Call after the transaction commits. PendingBroadcast sends on destruct, so
        // unset it inside rescue() to catch a refused socket connection.
        rescue(function () use ($id, $change) {
            $pending = broadcast(new ThreadUpdated($id, $change))->toOthers();
            unset($pending);
        });
    }
}
