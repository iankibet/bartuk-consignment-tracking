<?php

namespace App\Streams\Community;

use App\Models\Community\Answer;
use App\Models\Community\Post;
use App\Models\Community\Vote;
use App\Models\User;
use App\Services\Community\Content;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\DB;

/** "Helpful" votes. Upvote only, so the community rewards help instead of piling on. */
#[Permission('community')]
class VotesStream extends Stream
{
    /** @return array{status: string, voted: bool, score: int} */
    #[Permission('community.posts')]
    public function toggle(string $type, int $id): array
    {
        abort_unless(in_array($type, Vote::TARGETS, true), 404);
        /** @var User $user */
        $user = request()->user();
        $item = $type === 'post' ? Post::query()->with('space')->findOrFail($id) : Answer::query()->with('post.space')->findOrFail($id);
        $space = $item instanceof Post ? $item->space : $item->post->space;
        Content::assertCanContribute($user, $space);
        abort_if($item->user_id === $user->id, 422, "You can't vote on your own post.");

        $voted = DB::transaction(function () use ($user, $type, $item) {
            $deleted = Vote::query()->where(['user_id' => $user->id, 'votable_type' => $type, 'votable_id' => $item->id])->delete();
            if (! $deleted) {
                Vote::query()->create(['user_id' => $user->id, 'votable_type' => $type, 'votable_id' => $item->id]);
            }
            $item->forceFill(['score' => Vote::query()->where(['votable_type' => $type, 'votable_id' => $item->id])->count()])->saveQuietly();

            return ! $deleted;
        });

        return ['status' => 'success', 'voted' => $voted, 'score' => $item->score];
    }
}
