<?php

namespace App\Streams\Community;

use App\Models\Community\Attachment;
use App\Models\Community\Bookmark;
use App\Models\Community\Post;
use App\Models\Community\Space;
use App\Models\User;
use App\Services\Community\Attachments;
use App\Services\Community\Content;
use App\Services\Community\Following;
use App\Services\Community\Live;
use App\Services\Community\Present;
use App\Services\Community\SpaceAccess;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Create, read, edit and remove posts; moderators can also pin and lock them. */
#[Permission('community')]
class PostsStream extends Stream
{
    /** @return array{status: string, post: array<string, mixed>} */
    #[Permission('community.posts')]
    public function get(int $id): array
    {
        $post = Post::query()->with(['space', 'tags'])->findOrFail($id);
        Content::assertCanRead($this->user(), $post->space);
        if ($post->isHidden() && $post->user_id !== $this->user()->id && ! SpaceAccess::canModerate($this->user(), $post->space)) {
            abort(404, 'A moderator removed this post.');
        }

        return ['status' => 'success', 'post' => Present::thread($post, $this->user())];
    }

    /**
     * Spaces the user can post in, for the composer's picker.
     *
     * @return array{status: string, spaces: array<int, array<string, mixed>>}
     */
    #[Permission('community.posts')]
    public function composerOptions(): array
    {
        $user = $this->user();
        $spaces = Space::query()->where('status', 'active')->orderBy('position')->orderBy('name')->get()
            ->filter(fn (Space $space) => SpaceAccess::isMember($user, $space) || SpaceAccess::canModerate($user, $space))
            ->map(fn (Space $space) => [
                'id' => $space->id, 'name' => $space->name, 'slug' => $space->slug,
                'can_announce' => SpaceAccess::canModerate($user, $space),
            ])->values();

        return ['status' => 'success', 'spaces' => $spaces->all()];
    }

    /** @return array{status: string, message: string, post: array<string, mixed>} */
    #[Permission('community.posts')]
    public function create(): array
    {
        $user = $this->user();
        $data = Validator::validate(request()->all(), [
            'space_id' => ['required', 'integer', Rule::exists('community_spaces', 'id')],
            'type' => ['required', Rule::in(Post::TYPES)],
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'body' => ['required', 'string', 'max:50000'],
            'tags' => ['nullable'],
        ], ['space_id.required' => 'Pick a space to post in.']);

        $space = Space::query()->findOrFail($data['space_id']);
        Content::assertCanContribute($user, $space);
        $this->assertTypeAllowed($user, $space, $data['type']);
        $body = Content::clean($data['body'], 'body', 10);
        $files = Attachments::fromRequest();

        $post = DB::transaction(function () use ($user, $space, $data, $body) {
            $post = Post::query()->create([
                'space_id' => $space->id, 'user_id' => $user->id, 'type' => $data['type'],
                'title' => trim($data['title']), ...$body, 'last_activity_at' => now(),
            ]);
            Content::syncTags($post, $data['tags'] ?? null);

            return $post;
        });
        Attachments::store($user, $post, $files);
        Following::follow($user, $post);
        ShRepository::storeLog('community_post_created', "Posted \"{$post->title}\" in {$space->name}", $post);

        return ['status' => 'success', 'message' => 'Posted!', 'post' => Present::thread($post->fresh(['space', 'tags']), $user)];
    }

    /** @return array{status: string, message: string, post: array<string, mixed>} */
    #[Permission('community.posts')]
    public function update(?int $id = null): array
    {
        $user = $this->user();
        $post = Post::query()->with('space')->findOrFail($id ?? request()->integer('id'));
        Content::assertCanEdit($user, $post, $post->space);

        $data = Validator::validate(request()->all(), [
            'type' => ['required', Rule::in(Post::TYPES)],
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'body' => ['required', 'string', 'max:50000'],
            'tags' => ['nullable'],
        ]);
        if ($data['type'] !== $post->type) {
            $this->assertTypeAllowed($user, $post->space, $data['type']);
        }
        $body = Content::clean($data['body'], 'body', 10);
        $files = Attachments::fromRequest(Attachment::query()->where('attachable_type', 'post')->where('attachable_id', $post->id)->count());

        DB::transaction(function () use ($post, $data, $body) {
            $post->update([
                'type' => $data['type'], 'title' => trim($data['title']), ...$body, 'edited_at' => now(),
                // Only questions carry an accepted answer.
                'accepted_answer_id' => $data['type'] === 'question' ? $post->accepted_answer_id : null,
            ]);
            Content::syncTags($post, $data['tags'] ?? null);
        });
        Attachments::store($user, $post, $files);
        ShRepository::storeLog('community_post_updated', "Edited \"{$post->title}\"", $post);
        Live::thread($post, 'post.updated');

        return ['status' => 'success', 'message' => 'Post updated', 'post' => Present::thread($post->fresh(['space', 'tags']), $user)];
    }

    /** @return array{status: string, message: string, space: string} */
    #[Permission('community.posts')]
    public function destroy(?int $id = null): array
    {
        $user = $this->user();
        $post = Post::query()->with(['space', 'tags'])->findOrFail($id ?? request()->integer('id'));
        Content::assertCanEdit($user, $post, $post->space);

        $post->delete();
        $post->tags->each(fn ($tag) => $tag->forceFill(['posts_count' => $tag->posts()->whereNull('community_posts.deleted_at')->count()])->saveQuietly());
        ShRepository::storeLog(
            $post->user_id === $user->id ? 'community_post_deleted' : 'community_post_removed',
            ($post->user_id === $user->id ? 'Deleted' : 'Removed')." post \"{$post->title}\"",
            $post,
        );

        Live::thread($post, 'post.deleted');

        return ['status' => 'success', 'message' => 'Post deleted', 'space' => $post->space->slug];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function togglePin(?int $id = null): array
    {
        $post = $this->moderated($id);
        $post->update(['pinned_at' => $post->pinned_at ? null : now()]);
        ShRepository::storeLog('community_post_pinned', ($post->pinned_at ? 'Pinned' : 'Unpinned')." \"{$post->title}\"", $post);

        Live::thread($post, 'post.updated');

        return ['status' => 'success', 'message' => $post->pinned_at ? 'Pinned to the top of the space' : 'Unpinned'];
    }

    /** @return array{status: string, message: string} */
    #[Permission('community.posts')]
    public function toggleLock(?int $id = null): array
    {
        $post = $this->moderated($id);
        $post->update(['locked_at' => $post->locked_at ? null : now()]);
        ShRepository::storeLog('community_post_locked', ($post->locked_at ? 'Locked' : 'Unlocked')." \"{$post->title}\"", $post);

        Live::thread($post, 'post.updated');

        return ['status' => 'success', 'message' => $post->locked_at ? 'Locked: no new replies' : 'Unlocked'];
    }

    /** Save a post to read later (or un-save it). */
    #[Permission('community.posts')]
    public function toggleBookmark(?int $id = null): array
    {
        $post = $this->readable($id);
        $existing = Bookmark::query()->where('user_id', $this->user()->id)->where('post_id', $post->id)->first();
        $existing ? $existing->delete() : Bookmark::query()->create(['user_id' => $this->user()->id, 'post_id' => $post->id]);

        return ['status' => 'success', 'bookmarked' => ! $existing, 'message' => $existing ? 'Removed from saved' : 'Saved'];
    }

    /** Hear (or stop hearing) about new replies and comments on a post. */
    #[Permission('community.posts')]
    public function toggleFollow(?int $id = null): array
    {
        $post = $this->readable($id);
        $following = Following::isFollowing($this->user(), $post);
        $following ? Following::unfollow($this->user(), $post) : Following::follow($this->user(), $post);

        return ['status' => 'success', 'following' => ! $following, 'message' => $following
            ? 'You won’t be notified about this post'
            : 'You’ll be notified about new replies'];
    }

    private function readable(?int $id): Post
    {
        $post = Post::query()->with('space')->findOrFail($id ?? request()->integer('id'));
        Content::assertCanRead($this->user(), $post->space);
        abort_if($post->isHidden() && $post->user_id !== $this->user()->id && ! SpaceAccess::canModerate($this->user(), $post->space), 404);

        return $post;
    }

    private function moderated(?int $id): Post
    {
        $post = Post::query()->with('space')->findOrFail($id ?? request()->integer('id'));
        abort_unless(SpaceAccess::canModerate($this->user(), $post->space), 403, 'Only moderators can do that.');

        return $post;
    }

    private function assertTypeAllowed(User $user, Space $space, string $type): void
    {
        abort_if($type === 'announcement' && ! SpaceAccess::canModerate($user, $space), 403, 'Only moderators can post announcements.');
    }

    private function user(): User
    {
        return request()->user();
    }
}
