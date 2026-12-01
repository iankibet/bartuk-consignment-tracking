<?php

namespace App\Streams\Community;

use App\Models\Community\Post;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Services\Community\Present;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * What visitors see before signing in (the /explore pages). A guest stream
 * (config/streamline.php `guest_streams`), so there is no user and no
 * #[Permission]: every method is read-only and limited to what a stranger
 * may see. Spaces are listed by name and description; posts only from
 * spaces marked public; hidden content and attachments never.
 */
class PublicStream extends Stream
{
    /** The community front page: what it is, its spaces and a taste of public conversation. */
    public function overview(): array
    {
        $spaces = Space::query()->where('status', 'active')->orderBy('position')->orderBy('name')->get();
        $publicIds = $spaces->filter->isPublic()->pluck('id');
        $posts = $this->publicPosts()->with(['space', 'tags'])->orderByDesc('last_activity_at')->limit(6)->get();

        return [
            'status' => 'success',
            'indexable' => config('community.public_indexing'),
            'stats' => [
                'members' => SpaceMember::query()->where('status', 'active')->distinct()->count('user_id'),
                'spaces' => $spaces->count(),
                'answered' => Post::query()->visible()->whereIn('space_id', $spaces->pluck('id'))
                    ->where('type', 'question')->whereNotNull('accepted_answer_id')->count(),
            ],
            'spaces' => $spaces->map(fn (Space $space) => $this->spaceSummary($space, $publicIds->contains($space->id)))->values(),
            'recent' => Present::cards($posts, null)->values(),
        ];
    }

    /** One space's public face. Private spaces show who they're for, never their posts. */
    public function space(string $slug): array
    {
        $space = Space::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();

        return ['status' => 'success', 'indexable' => config('community.public_indexing'), 'space' => $this->spaceSummary($space, $space->isPublic())];
    }

    /** Posts from public spaces (or one public space), newest activity first. */
    public function feed(?string $space = null): array
    {
        $query = $this->publicPosts()->with(['space', 'tags']);
        if (filled($space)) {
            $scoped = Space::query()->where('slug', $space)->where('status', 'active')->firstOrFail();
            abort_unless($scoped->isPublic(), 403, 'Sign in and join this space to read it.');
            $query->where('space_id', $scoped->id)->orderByRaw('pinned_at is null');
        }
        if (in_array(request()->input('type'), Post::TYPES, true)) {
            $query->where('type', request()->input('type'));
        }
        if (filled(request()->input('tag'))) {
            $query->whereHas('tags', fn (Builder $q) => $q->where('slug', request()->input('tag')));
        }
        $term = trim((string) request()->input('q'));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit($term, 100, '')).'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('body_text', 'like', $like));
        }
        match (request()->input('filter')) {
            'top' => $query->orderByDesc('score')->orderByDesc('created_at'),
            'unanswered' => $query->where('type', 'question')->where('answers_count', 0)->orderByDesc('created_at'),
            default => $query->orderByDesc('last_activity_at'),
        };

        $page = $query->paginate(15);

        return [
            'status' => 'success',
            'data' => Present::cards($page->getCollection(), null)->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }

    /**
     * A post in a public space. For a post elsewhere, say only which space it's
     * in so the page can offer sign-in (no title or content).
     */
    public function post(int $id): array
    {
        $post = Post::query()->visible()->with(['space', 'tags'])->findOrFail($id);
        if (! $post->space->isPublic()) {
            return ['status' => 'success', 'locked' => true, 'space' => ['name' => $post->space->name, 'slug' => $post->space->slug, 'access' => $post->space->access]];
        }

        return ['status' => 'success', 'locked' => false, 'indexable' => config('community.public_indexing'), 'post' => Present::publicThread($post)];
    }

    /** @return Builder<Post> */
    private function publicPosts(): Builder
    {
        return Post::query()->visible()->whereIn('space_id', Space::query()
            ->where('visibility', 'public')->where('status', 'active')->where('access', '!=', 'entitlement')->select('id'));
    }

    /** @return array<string, mixed> */
    private function spaceSummary(Space $space, bool $public): array
    {
        return [
            'name' => $space->name,
            'slug' => $space->slug,
            'description' => $space->description,
            'access' => $space->access,
            'public' => $public,
            'members_count' => $space->members_count,
            'posts_count' => $public ? Post::query()->visible()->where('space_id', $space->id)->count() : null,
        ];
    }
}
