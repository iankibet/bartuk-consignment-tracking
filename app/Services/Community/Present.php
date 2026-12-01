<?php

namespace App\Services\Community;

use App\Models\Community\Answer;
use App\Models\Community\Attachment;
use App\Models\Community\Bookmark;
use App\Models\Community\Comment;
use App\Models\Community\Post;
use App\Models\Community\Vote;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns content into the arrays the SPA reads. Authors are always shown by
 * alias; user ids, names and emails never leave the server here.
 */
class Present
{
    /**
     * Feed cards.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, array<string, mixed>>
     */
    public static function cards(Collection $posts, ?User $viewer): Collection
    {
        $aliases = Content::aliases($posts->pluck('user_id'));
        $voted = $viewer ? self::votedIds($viewer, 'post', $posts->pluck('id')) : collect();
        $saved = $viewer ? Bookmark::query()->where('user_id', $viewer->id)->whereIn('post_id', $posts->pluck('id'))->pluck('post_id') : collect();
        $files = Attachment::query()->where('attachable_type', 'post')->whereIn('attachable_id', $posts->pluck('id'))
            ->selectRaw('attachable_id, count(*) as total')->groupBy('attachable_id')->pluck('total', 'attachable_id');

        return $posts->map(fn (Post $post) => [
            'id' => $post->id,
            'type' => $post->type,
            'title' => $post->title,
            'excerpt' => Str::limit($post->body_text, 220),
            'space' => ['name' => $post->space->name, 'slug' => $post->space->slug],
            'author' => $aliases[$post->user_id] ?? 'member',
            'mine' => $post->user_id === $viewer?->id,
            'score' => $post->score,
            'voted' => $voted->contains($post->id),
            'bookmarked' => $saved->contains($post->id),
            'files_count' => (int) ($files[$post->id] ?? 0),
            'answers_count' => $post->answers_count,
            'comments_count' => $post->comments_count,
            'answered' => $post->accepted_answer_id !== null,
            'pinned' => $post->pinned_at !== null,
            'hidden' => $post->isHidden(),
            'locked' => $post->locked_at !== null,
            'tags' => $post->tags->map(fn ($tag) => ['name' => $tag->name, 'slug' => $tag->slug])->values(),
            'created_at' => $post->created_at,
            'last_activity_at' => $post->last_activity_at,
        ]);
    }

    /**
     * A full post page: the post, its answers/replies and all comments.
     *
     * @return array<string, mixed>
     */
    public static function thread(Post $post, User $viewer): array
    {
        $space = $post->space;
        $canModerate = SpaceAccess::canModerate($viewer, $space);
        // Hidden items stay visible to their author and to moderators, flagged as hidden.
        $seen = fn ($item) => ! $item->isHidden() || $canModerate || $item->user_id === $viewer->id;
        $answers = $post->answers()->orderBy('created_at')->get()->filter($seen)->values();
        $comments = Comment::query()->where('post_id', $post->id)->orderBy('created_at')->get()->filter($seen)->values();
        $aliases = Content::aliases($answers->pluck('user_id')
            ->merge($comments->pluck('user_id'))->push($post->user_id));
        $votedPosts = self::votedIds($viewer, 'post', [$post->id]);
        $votedAnswers = self::votedIds($viewer, 'answer', $answers->pluck('id'));
        $files = Attachments::forPost($post)->map(fn (Attachment $a) => [$a, Attachments::present($a)]);
        $filesFor = fn (string $type, int $id) => $files
            ->filter(fn ($pair) => $pair[0]->attachable_type === $type && $pair[0]->attachable_id === $id)
            ->map(fn ($pair) => $pair[1])->values();

        $commentsFor = fn (string $type, int $id) => $comments
            ->where('commentable_type', $type)->where('commentable_id', $id)
            ->map(fn (Comment $comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'author' => $aliases[$comment->user_id] ?? 'member',
                'mine' => $comment->user_id === $viewer->id,
                'can_edit' => $comment->user_id === $viewer->id || $canModerate,
                'edited' => $comment->edited_at !== null,
                ...self::moderationState($comment),
                'created_at' => $comment->created_at,
            ])->values();

        // Accepted answer first, then most helpful, then oldest.
        $sorted = $answers->sortBy([
            fn (Answer $a, Answer $b) => ($b->id === $post->accepted_answer_id) <=> ($a->id === $post->accepted_answer_id),
            fn (Answer $a, Answer $b) => $b->score <=> $a->score,
            fn (Answer $a, Answer $b) => $a->created_at <=> $b->created_at,
        ])->values();

        return [
            'id' => $post->id,
            'type' => $post->type,
            'title' => $post->title,
            'body_html' => $post->body_html,
            'space' => ['id' => $space->id, 'name' => $space->name, 'slug' => $space->slug],
            'author' => $aliases[$post->user_id] ?? 'member',
            'mine' => $post->user_id === $viewer->id,
            'score' => $post->score,
            'voted' => $votedPosts->contains($post->id),
            'bookmarked' => Bookmark::query()->where('user_id', $viewer->id)->where('post_id', $post->id)->exists(),
            'following' => Following::isFollowing($viewer, $post),
            'attachments' => $filesFor('post', $post->id),
            'edited' => $post->edited_at !== null,
            'pinned' => $post->pinned_at !== null,
            'locked' => $post->locked_at !== null,
            'accepted_answer_id' => $post->accepted_answer_id,
            ...self::moderationState($post),
            'tags' => $post->tags->map(fn ($tag) => ['name' => $tag->name, 'slug' => $tag->slug])->values(),
            'created_at' => $post->created_at,
            'can_edit' => Content::canEdit($viewer, $post, $space),
            'can_moderate' => $canModerate,
            'can_accept' => $post->isQuestion() && ($post->user_id === $viewer->id || $canModerate),
            'can_contribute' => (SpaceAccess::isMember($viewer, $space) || $canModerate)
                && (! $post->isLocked() || $canModerate) && ! Profiles::for($viewer)->isRestricted(),
            'comments' => $commentsFor('post', $post->id),
            'answers' => $sorted->map(fn (Answer $answer) => [
                'id' => $answer->id,
                'body_html' => $answer->body_html,
                'author' => $aliases[$answer->user_id] ?? 'member',
                'is_op' => $answer->user_id === $post->user_id,
                'mine' => $answer->user_id === $viewer->id,
                'score' => $answer->score,
                'voted' => $votedAnswers->contains($answer->id),
                'accepted' => $answer->id === $post->accepted_answer_id,
                'attachments' => $filesFor('answer', $answer->id),
                'edited' => $answer->edited_at !== null,
                'can_edit' => $answer->user_id === $viewer->id || $canModerate,
                ...self::moderationState($answer),
                'created_at' => $answer->created_at,
                'comments' => $commentsFor('answer', $answer->id),
            ]),
        ];
    }

    /**
     * A public space's post for a visitor who isn't signed in: read-only, no
     * hidden items, and no attachments (files stay behind sign-in).
     *
     * @return array<string, mixed>
     */
    public static function publicThread(Post $post): array
    {
        $answers = $post->answers()->visible()->get();
        $comments = Comment::query()->visible()->where('post_id', $post->id)->orderBy('created_at')->get();
        $aliases = Content::aliases($answers->pluck('user_id')->merge($comments->pluck('user_id'))->push($post->user_id));
        $files = Attachment::query()->where('post_id', $post->id)->get()->groupBy(fn (Attachment $a) => $a->attachable_type.':'.$a->attachable_id);
        $commentsFor = fn (string $type, int $id) => $comments->where('commentable_type', $type)->where('commentable_id', $id)
            ->map(fn (Comment $c) => ['id' => $c->id, 'body' => $c->body, 'author' => $aliases[$c->user_id] ?? 'member', 'edited' => $c->edited_at !== null, 'created_at' => $c->created_at])
            ->values();
        $sorted = $answers->sortBy([
            fn (Answer $a, Answer $b) => ($b->id === $post->accepted_answer_id) <=> ($a->id === $post->accepted_answer_id),
            fn (Answer $a, Answer $b) => $b->score <=> $a->score,
            fn (Answer $a, Answer $b) => $a->created_at <=> $b->created_at,
        ])->values();

        return [
            'id' => $post->id,
            'type' => $post->type,
            'title' => $post->title,
            'body_html' => $post->body_html,
            'excerpt' => Str::limit($post->body_text, 160),
            'space' => ['name' => $post->space->name, 'slug' => $post->space->slug, 'access' => $post->space->access],
            'author' => $aliases[$post->user_id] ?? 'member',
            'score' => $post->score,
            'edited' => $post->edited_at !== null,
            'pinned' => $post->pinned_at !== null,
            'locked' => $post->locked_at !== null,
            'tags' => $post->tags->map(fn ($tag) => ['name' => $tag->name, 'slug' => $tag->slug])->values(),
            'created_at' => $post->created_at,
            'files_count' => ($files['post:'.$post->id] ?? collect())->count(),
            'comments' => $commentsFor('post', $post->id),
            'answers' => $sorted->map(fn (Answer $answer) => [
                'id' => $answer->id,
                'body_html' => $answer->body_html,
                'author' => $aliases[$answer->user_id] ?? 'member',
                'is_op' => $answer->user_id === $post->user_id,
                'score' => $answer->score,
                'accepted' => $answer->id === $post->accepted_answer_id,
                'edited' => $answer->edited_at !== null,
                'files_count' => ($files['answer:'.$answer->id] ?? collect())->count(),
                'created_at' => $answer->created_at,
                'comments' => $commentsFor('answer', $answer->id),
            ]),
        ];
    }

    /**
     * Only authors and moderators ever receive hidden items, so the reason is theirs to see.
     *
     * @return array{hidden: bool, hidden_reason: ?string}
     */
    private static function moderationState(Post|Answer|Comment $item): array
    {
        return ['hidden' => $item->isHidden(), 'hidden_reason' => $item->isHidden() ? $item->hidden_reason : null];
    }

    /**
     * @param  iterable<int>  $ids
     * @return Collection<int, int>
     */
    private static function votedIds(User $viewer, string $type, iterable $ids): Collection
    {
        return Vote::query()->where('user_id', $viewer->id)->where('votable_type', $type)
            ->whereIn('votable_id', collect($ids))->pluck('votable_id');
    }
}
