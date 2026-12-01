<?php

namespace Database\Seeders;

use App\Models\Community\Answer;
use App\Models\Community\Bookmark;
use App\Models\Community\Comment;
use App\Models\Community\Entitlement;
use App\Models\Community\Follow;
use App\Models\Community\Identity;
use App\Models\Community\ModerationAction;
use App\Models\Community\Post;
use App\Models\Community\Profile;
use App\Models\Community\Report;
use App\Models\Community\Space;
use App\Models\Community\SpaceMember;
use App\Models\Community\Tag;
use App\Models\Community\Vote;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\User;
use Iankibet\Shbackend\App\Repositories\RoleRepository;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

/**
 * Local demo data: a Super Admin with every admin permission, plus two
 * records for each community table so the UI has something to show.
 * Safe to re-run (everything is upserted by a natural key).
 *
 * Logins (local only):
 *   timomch@gmail.com / timomch@gmail.com  (Super Admin)
 *   amina@example.test / password          (member, moderator of "Getting Started")
 *   brian@example.test / password          (member)
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // ── Admin department with every permission module ─────────────
        $department = Department::query()->updateOrCreate(
            ['name' => 'Super Administrators'],
            ['description' => 'Full access to every module'],
        );
        $this->grantAllPermissions($department);

        Department::query()->updateOrCreate(
            ['name' => 'Community Team'],
            ['description' => 'Looks after spaces and moderation'],
        );

        // ── Users ─────────────────────────────────────────────────────
        $admin = User::query()->updateOrCreate(['email' => 'timomch@gmail.com'], [
            'name' => 'Super Admin',
            'phone' => '+254700000001',
            'role' => 'admin',
            'department_id' => $department->id,
            'password' => 'timomch@gmail.com',
            'email_verified_at' => now(),
        ]);
        $amina = User::query()->updateOrCreate(['email' => 'amina@example.test'], [
            'name' => 'Amina Wanjiru', 'phone' => '+254700000002', 'role' => 'client',
            'password' => 'password', 'email_verified_at' => now(),
        ]);
        $brian = User::query()->updateOrCreate(['email' => 'brian@example.test'], [
            'name' => 'Brian Otieno', 'phone' => '+254700000003', 'role' => 'client',
            'password' => 'password', 'email_verified_at' => now(),
        ]);

        // ── Profiles (public aliases) ─────────────────────────────────
        foreach ([[$admin, 'steady-harbor-1001', 'Keeping the lights on.'], [$amina, 'curious-otter-2002', 'Always asking why.'], [$brian, 'calm-falcon-3003', 'Here to learn and help.']] as [$user, $alias, $bio]) {
            Profile::query()->updateOrCreate(['user_id' => $user->id], ['alias' => $alias, 'bio' => $bio]);
        }

        // ── Identities + entitlements (from external providers) ───────
        foreach ([[$amina, '1001'], [$brian, '1002']] as [$user, $subject]) {
            Identity::query()->updateOrCreate(
                ['provider' => 'prepsaret', 'subject' => $subject],
                ['user_id' => $user->id, 'last_login_at' => now()->subDay()],
            );
        }
        Entitlement::query()->updateOrCreate(
            ['user_id' => $amina->id, 'provider' => 'prepsaret', 'key' => 'course:5500'],
            ['granted_at' => now()->subWeek(), 'revoked_at' => null],
        );
        Entitlement::query()->updateOrCreate(
            ['user_id' => $brian->id, 'provider' => 'prepsaret', 'key' => 'course:5501'],
            ['granted_at' => now()->subWeek(), 'revoked_at' => null],
        );

        // ── Spaces + members ──────────────────────────────────────────
        $general = Space::query()->updateOrCreate(['slug' => 'getting-started'], [
            'name' => 'Getting Started',
            'description' => 'Introduce yourself and ask anything about the community.',
            'access' => 'open', 'status' => 'active', 'position' => 1, 'created_by' => $admin->id,
        ]);
        $study = Space::query()->updateOrCreate(['slug' => 'study-group'], [
            'name' => 'Study Group',
            'description' => 'A smaller space for focused study. Join requests are approved by moderators.',
            'access' => 'request', 'status' => 'active', 'position' => 2, 'created_by' => $admin->id,
        ]);

        $this->member($general, $admin, 'active', 'moderator');
        $this->member($study, $admin, 'active', 'moderator');
        $this->member($general, $amina, 'active', 'moderator');
        $this->member($general, $brian, 'active', 'member');
        $this->member($study, $amina, 'active', 'member');
        $this->member($study, $brian, 'pending', 'member');
        $general->refreshMembersCount();
        $study->refreshMembersCount();

        // ── Tags ──────────────────────────────────────────────────────
        $tagHelp = Tag::query()->updateOrCreate(['slug' => 'help'], ['name' => 'help']);
        $tagIntro = Tag::query()->updateOrCreate(['slug' => 'introductions'], ['name' => 'introductions']);

        // ── Posts ─────────────────────────────────────────────────────
        $question = $this->post($general, $brian, 'question', 'How do I change my public alias?',
            '<p>I got a random alias when I joined. Can I pick my own, and will old posts update?</p>');
        $discussion = $this->post($general, $amina, 'discussion', 'Say hello: introduce yourself here',
            '<p>New here? Tell us what you are working on and what you hope to learn.</p>');
        $question->tags()->sync([$tagHelp->id]);
        $discussion->tags()->sync([$tagIntro->id]);
        foreach ([$tagHelp, $tagIntro] as $tag) {
            $tag->forceFill(['posts_count' => $tag->belongsToMany(Post::class, 'community_post_tag')->count()])->saveQuietly();
        }

        // ── Answers / replies ─────────────────────────────────────────
        $answer = $this->answer($question, $amina,
            '<p>Yes: open your profile from the menu and edit the alias. Old posts show the new alias straight away.</p>');
        $this->answer($discussion, $brian,
            '<p>Hi all, I am Brian. Preparing for exams and happy to share notes.</p>');
        $question->forceFill(['accepted_answer_id' => $answer->id])->saveQuietly();

        // ── Comments ──────────────────────────────────────────────────
        $comment = Comment::query()->updateOrCreate(
            ['commentable_type' => 'answer', 'commentable_id' => $answer->id, 'user_id' => $brian->id],
            ['post_id' => $question->id, 'body' => 'That worked, thank you!'],
        );
        $spam = Comment::query()->updateOrCreate(
            ['commentable_type' => 'post', 'commentable_id' => $discussion->id, 'user_id' => $brian->id],
            ['post_id' => $discussion->id, 'body' => 'Check out my channel for cheap exam answers!!!'],
        );

        // ── Votes (helpful) ───────────────────────────────────────────
        Vote::query()->firstOrCreate(['user_id' => $brian->id, 'votable_type' => 'answer', 'votable_id' => $answer->id]);
        Vote::query()->firstOrCreate(['user_id' => $amina->id, 'votable_type' => 'post', 'votable_id' => $question->id]);
        $answer->forceFill(['score' => 1])->saveQuietly();
        $question->forceFill(['score' => 1])->saveQuietly();

        // ── Bookmarks + follows ───────────────────────────────────────
        Bookmark::query()->firstOrCreate(['user_id' => $amina->id, 'post_id' => $question->id]);
        Bookmark::query()->firstOrCreate(['user_id' => $brian->id, 'post_id' => $discussion->id]);
        foreach ([[$brian, $question], [$amina, $question], [$amina, $discussion], [$brian, $discussion]] as [$user, $post]) {
            Follow::query()->firstOrCreate(['user_id' => $user->id, 'post_id' => $post->id]);
        }

        // ── Reports: one open, one resolved ──────────────────────────
        Report::query()->updateOrCreate(
            ['user_id' => $amina->id, 'reportable_type' => 'comment', 'reportable_id' => $spam->id],
            ['post_id' => $discussion->id, 'space_id' => $general->id, 'reason' => 'spam',
                'note' => 'Advertising answers for sale.', 'status' => 'open',
                'resolution' => null, 'resolved_by' => null, 'resolved_at' => null],
        );
        Report::query()->updateOrCreate(
            ['user_id' => $amina->id, 'reportable_type' => 'comment', 'reportable_id' => $comment->id],
            ['post_id' => $question->id, 'space_id' => $general->id, 'reason' => 'off_topic',
                'note' => 'Reported by mistake.', 'status' => 'resolved',
                'resolution' => 'dismissed', 'resolved_by' => $admin->id, 'resolved_at' => now()->subHour()],
        );

        // ── Moderation audit trail ────────────────────────────────────
        ModerationAction::query()->updateOrCreate(
            ['action' => 'hidden', 'target_type' => 'comment', 'target_id' => $comment->id],
            ['actor_id' => $admin->id, 'space_id' => $general->id, 'subject_user_id' => $brian->id, 'reason' => 'Checking a report'],
        );
        ModerationAction::query()->updateOrCreate(
            ['action' => 'restored', 'target_type' => 'comment', 'target_id' => $comment->id],
            ['actor_id' => $admin->id, 'space_id' => $general->id, 'subject_user_id' => $brian->id, 'reason' => 'Report dismissed, comment is fine'],
        );

        $question->refreshCounts();
        $discussion->refreshCounts();
    }

    /** Give the department every admin permission of every module (as the Departments UI would). */
    private function grantAllPermissions(Department $department): void
    {
        $modules = collect(RoleRepository::getRolePermissions('admin', true))->reject(fn (string $m): bool => $m === 'common');

        foreach ($modules as $module) {
            $permissions = array_values(array_unique(RoleRepository::getModulePermissions('admin', $module)));
            if ($permissions === []) {
                continue;
            }

            $urls = (new RoleRepository)->extractRoleUrls($module, $permissions, 'admin');

            DepartmentPermission::query()->updateOrCreate(
                ['department_id' => $department->id, 'module' => $module],
                [
                    'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                    'urls' => json_encode(array_values(Arr::wrap($urls)), JSON_THROW_ON_ERROR),
                ],
            );
        }
    }

    private function member(Space $space, User $user, string $status, string $role): void
    {
        SpaceMember::query()->updateOrCreate(
            ['space_id' => $space->id, 'user_id' => $user->id],
            ['status' => $status, 'role' => $role, 'joined_at' => $status === 'active' ? now()->subDays(3) : null],
        );
    }

    private function post(Space $space, User $user, string $type, string $title, string $html): Post
    {
        return Post::query()->updateOrCreate(['space_id' => $space->id, 'title' => $title], [
            'user_id' => $user->id, 'type' => $type, 'body_html' => $html,
            'body_text' => trim(strip_tags($html)), 'last_activity_at' => now(),
        ]);
    }

    private function answer(Post $post, User $user, string $html): Answer
    {
        return Answer::query()->updateOrCreate(['post_id' => $post->id, 'user_id' => $user->id], [
            'body_html' => $html, 'body_text' => trim(strip_tags($html)),
        ]);
    }
}
