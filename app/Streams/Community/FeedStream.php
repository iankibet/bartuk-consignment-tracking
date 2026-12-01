<?php

namespace App\Streams\Community;

use App\Models\Community\Bookmark;
use App\Models\Community\Post;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\User;
use App\Services\Community\Content;
use App\Services\Community\Present;
use App\Services\Community\SpaceAccess;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;

/**
 * The member feed: posts from every space the user belongs to, or one space.
 * It is a card list, not a table, so it returns a Laravel paginator of
 * presented cards (same envelope tableResponse uses) instead of ->tableResponse().
 */
#[Permission('community')]
class FeedStream extends Stream
{
    public const FILTERS = ['recent', 'top', 'unanswered'];

    /** @return array<string, mixed> */
    #[Permission('community.posts')]
    public function list(?string $space = null): array
    {
        /** @var User $user */
        $user = request()->user();
        $query = Post::query()->with(['space', 'tags']);

        $scoped = null;
        $saved = request()->boolean('saved');
        if ($saved) {
            // Saved posts, newest save first, still limited to spaces the reader can see.
            $query->whereIn('id', Bookmark::query()->where('user_id', $user->id)->select('post_id'));
        }
        if (filled($space)) {
            $scoped = Space::query()->where('slug', $space)->firstOrFail();
            Content::assertCanRead($user, $scoped);
            $query->where('space_id', $scoped->id);
        } elseif (! SpaceAccess::isStaff($user)) {
            $query->whereIn('space_id', SpaceMember::query()
                ->where('user_id', $user->id)->where('status', 'active')->select('space_id'));
        }

        // Hidden posts drop out of feeds, except for their author and the space's moderators.
        if (! SpaceAccess::isStaff($user) && ! ($scoped && SpaceAccess::canModerate($user, $scoped))) {
            $query->where(fn (Builder $q) => $q->whereNull('hidden_at')->orWhere('user_id', $user->id));
        }

        $this->applyFilters($query);
        $filter = in_array(request()->input('filter'), self::FILTERS, true) ? request()->input('filter') : 'recent';
        match ($saved && $filter === 'recent' ? 'saved' : $filter) {
            'saved' => $query->orderByDesc(Bookmark::query()->select('id')->where('user_id', $user->id)
                ->whereColumn('post_id', 'community_posts.id')->limit(1)),
            'top' => $query->orderByDesc('score')->orderByDesc('created_at'),
            'unanswered' => $query->where('type', 'question')->where('answers_count', 0)->orderByDesc('created_at'),
            default => $query
                ->when($scoped, fn (Builder $q) => $q->orderByRaw('pinned_at is null'))
                ->orderByDesc('last_activity_at'),
        };

        $page = $query->paginate(min(max(request()->integer('per_page', 15), 5), 50));
        $cards = Present::cards($page->getCollection(), $user);

        return [
            'status' => 'success',
            'data' => $cards->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }

    /** @param  Builder<Post>  $query */
    private function applyFilters(Builder $query): void
    {
        if (in_array(request()->input('type'), Post::TYPES, true)) {
            $query->where('type', request()->input('type'));
        }
        if (filled(request()->input('tag'))) {
            $query->whereHas('tags', fn (Builder $q) => $q->where('slug', request()->input('tag')));
        }
        $term = trim((string) request()->input('q'));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('body_text', 'like', $like));
        }
    }
}
