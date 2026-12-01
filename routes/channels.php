<?php

use App\Models\Community\Post;
use App\Models\User;
use App\Services\Community\SpaceAccess;
use Illuminate\Support\Facades\Broadcast;

// A post's live channel: anyone who may read the post. Events carry only
// hints, so the thread itself is always refetched through PostsStream::get.
Broadcast::channel('community.post.{postId}', function (User $user, int $postId) {
    $post = Post::query()->with('space')->find($postId);
    if (! $post || ! SpaceAccess::canView($user, $post->space)) {
        return false;
    }

    return ! $post->isHidden() || $post->user_id === $user->id || SpaceAccess::canModerate($user, $post->space);
});
