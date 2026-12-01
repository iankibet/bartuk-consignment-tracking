<?php

namespace App\Models\Community;

use App\Models\Community\Concerns\Hideable;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A post in a space. Questions collect answers; other types collect replies. */
#[Table('community_posts')]
#[Fillable(['space_id', 'user_id', 'type', 'title', 'body_html', 'body_text', 'edited_at', 'last_activity_at', 'locked_at', 'pinned_at', 'accepted_answer_id', 'hidden_at', 'hidden_reason'])]
class Post extends Model
{
    use Hideable, SoftDeletes;

    public const TYPES = ['question', 'discussion', 'tip', 'win', 'announcement'];

    /** @return BelongsTo<Space, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Answer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'community_post_tag');
    }

    public function isQuestion(): bool
    {
        return $this->type === 'question';
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /** Recount answers and comments, and bump activity. */
    public function refreshCounts(bool $touchActivity = false): void
    {
        $this->forceFill([
            'answers_count' => $this->answers()->visible()->count(),
            'comments_count' => Comment::query()->visible()->where('post_id', $this->id)->count(),
            'last_activity_at' => $touchActivity ? now() : $this->last_activity_at,
        ])->saveQuietly();
    }

    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime', 'hidden_at' => 'datetime', 'last_activity_at' => 'datetime',
            'locked_at' => 'datetime', 'pinned_at' => 'datetime',
            'score' => 'integer', 'answers_count' => 'integer', 'comments_count' => 'integer',
        ];
    }
}
