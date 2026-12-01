<?php

namespace App\Streams\Community;

use App\Models\Community\Answer;
use App\Models\Community\Comment;
use App\Models\Community\Post;
use App\Models\User;
use App\Services\Community\Content;
use App\Services\Community\Following;
use App\Services\Community\Live;
use App\Services\Community\Profiles;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Short plain-text comments under a post or an answer. */
#[Permission('community')]
class CommentsStream extends Stream
{
    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function create(): array
    {
        $user = $this->user();
        $data = Validator::validate(request()->all(), [
            'target_type' => ['required', Rule::in(Comment::TARGETS)],
            'target_id' => ['required', 'integer'],
            'body' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $target = $data['target_type'] === 'post'
            ? Post::query()->findOrFail($data['target_id'])
            : Answer::query()->findOrFail($data['target_id']);
        $post = $target instanceof Post ? $target : $target->post;
        $post->loadMissing('space');
        Content::assertCanContribute($user, $post->space);
        Content::assertOpen($user, $post);

        Comment::query()->create([
            'commentable_type' => $data['target_type'], 'commentable_id' => $target->id,
            'post_id' => $post->id, 'user_id' => $user->id, 'body' => trim($data['body']),
        ]);
        $post->refreshCounts(touchActivity: true);
        ShRepository::storeLog('community_comment_created', "Commented on \"{$post->title}\"", $post);
        Live::thread($post, 'comment.created');

        // Followers hear about it; whoever wrote the commented item gets the personal version.
        Following::notify($post, $user, $target->user_id, 'community_comment_added', [
            'alias' => Profiles::for($user)->alias,
            'title' => $post->title,
            'action' => 'commented on',
            'post_id' => $post->id,
        ]);
        Following::follow($user, $post);

        return ['status' => 'success', 'message' => 'Comment added'];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function update(?int $id = null): array
    {
        $comment = Comment::query()->with('post.space')->findOrFail($id ?? request()->integer('id'));
        Content::assertCanEdit($this->user(), $comment, $comment->post->space);
        $data = Validator::validate(request()->all(), ['body' => ['required', 'string', 'min:2', 'max:1000']]);
        $comment->update(['body' => trim($data['body']), 'edited_at' => now()]);
        Live::thread($comment->post_id, 'comment.updated');

        return ['status' => 'success', 'message' => 'Comment updated'];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function destroy(?int $id = null): array
    {
        $comment = Comment::query()->with('post.space')->findOrFail($id ?? request()->integer('id'));
        Content::assertCanEdit($this->user(), $comment, $comment->post->space);
        $comment->delete();
        $comment->post->refreshCounts();
        ShRepository::storeLog('community_comment_deleted', "Deleted a comment on \"{$comment->post->title}\"", $comment->post);
        Live::thread($comment->post_id, 'comment.deleted');

        return ['status' => 'success', 'message' => 'Comment deleted'];
    }

    private function user(): User
    {
        return request()->user();
    }
}
