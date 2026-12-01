<?php

namespace App\Streams\Community;

use App\Models\Community\Answer;
use App\Models\Community\Attachment;
use App\Models\Community\Comment;
use App\Models\Community\Post;
use App\Models\User;
use App\Services\Community\Attachments;
use App\Services\Community\Content;
use App\Services\Community\Following;
use App\Services\Community\Live;
use App\Services\Community\Profiles;
use App\Services\Community\SpaceAccess;
use App\Services\Notifier;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Answers to questions and replies to other posts; the asker (or a moderator) accepts one. */
#[Permission('community')]
class AnswersStream extends Stream
{
    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function create(int $postId): array
    {
        $user = $this->user();
        $post = Post::query()->with('space')->findOrFail($postId);
        Content::assertCanContribute($user, $post->space);
        Content::assertOpen($user, $post);

        $data = Validator::validate(request()->all(), ['body' => ['required', 'string', 'max:50000']]);
        $files = Attachments::fromRequest();
        $answer = DB::transaction(function () use ($post, $user, $data) {
            $answer = Answer::query()->create(['post_id' => $post->id, 'user_id' => $user->id, ...Content::clean($data['body'])]);
            $post->refreshCounts(touchActivity: true);

            return $answer;
        });
        ShRepository::storeLog('community_answer_created', ($post->isQuestion() ? 'Answered' : 'Replied to')." \"{$post->title}\"", $post);

        Attachments::store($user, $answer, $files);

        // Followers hear about it; the author gets the personal version.
        Following::notify($post, $user, $post->user_id, 'community_post_answered', [
            'alias' => Profiles::for($user)->alias,
            'title' => $post->title,
            'action' => $post->isQuestion() ? 'answered' : 'replied to',
            'post_id' => $post->id,
        ]);
        Following::follow($user, $post);

        Live::thread($post, 'answer.created');

        return ['status' => 'success', 'message' => $post->isQuestion() ? 'Answer posted' : 'Reply posted', 'id' => $answer->id];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function update(?int $id = null): array
    {
        $user = $this->user();
        $answer = Answer::query()->with('post.space')->findOrFail($id ?? request()->integer('id'));
        Content::assertCanEdit($user, $answer, $answer->post->space);

        $data = Validator::validate(request()->all(), ['body' => ['required', 'string', 'max:50000']]);
        $files = Attachments::fromRequest(Attachment::query()->where('attachable_type', 'answer')->where('attachable_id', $answer->id)->count());
        $answer->update([...Content::clean($data['body']), 'edited_at' => now()]);
        Attachments::store($user, $answer, $files);
        ShRepository::storeLog('community_answer_updated', "Edited a reply on \"{$answer->post->title}\"", $answer->post);
        Live::thread($answer->post, 'answer.updated');

        return ['status' => 'success', 'message' => 'Saved'];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function destroy(?int $id = null): array
    {
        $user = $this->user();
        $answer = Answer::query()->with('post.space')->findOrFail($id ?? request()->integer('id'));
        Content::assertCanEdit($user, $answer, $answer->post->space);
        $post = $answer->post;

        DB::transaction(function () use ($answer, $post) {
            Comment::query()->where('commentable_type', 'answer')->where('commentable_id', $answer->id)->delete();
            $answer->delete();
            if ($post->accepted_answer_id === $answer->id) {
                $post->forceFill(['accepted_answer_id' => null])->saveQuietly();
            }
            $post->refreshCounts();
        });
        ShRepository::storeLog('community_answer_deleted', "Deleted a reply on \"{$post->title}\"", $post);
        Live::thread($post, 'answer.deleted');

        return ['status' => 'success', 'message' => 'Deleted'];
    }

    /** Mark (or unmark) the answer that solved a question. */
    #[Permission('community.posts')]
    public function accept(?int $id = null): array
    {
        $user = $this->user();
        $answer = Answer::query()->with(['post.space', 'user'])->findOrFail($id ?? request()->integer('id'));
        $post = $answer->post;
        abort_unless($post->isQuestion(), 422, 'Only questions have an accepted answer.');
        abort_unless($post->user_id === $user->id || SpaceAccess::canModerate($user, $post->space), 403, 'Only the person who asked can accept an answer.');

        $accepting = $post->accepted_answer_id !== $answer->id;
        $post->forceFill(['accepted_answer_id' => $accepting ? $answer->id : null])->saveQuietly();
        ShRepository::storeLog('community_answer_accepted', ($accepting ? 'Accepted' : 'Unaccepted')." an answer on \"{$post->title}\"", $post);

        Live::thread($post, 'answer.accepted');

        if ($accepting && $answer->user_id !== $user->id) {
            Notifier::send('community_answer_accepted', $answer->user, ['title' => $post->title, 'post_id' => $post->id]);
        }

        return ['status' => 'success', 'message' => $accepting ? 'Marked as the accepted answer' : 'Accepted mark removed'];
    }

    private function user(): User
    {
        return request()->user();
    }
}
