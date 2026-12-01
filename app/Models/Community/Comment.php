<?php

namespace App\Models\Community;

use App\Models\Community\Concerns\Hideable;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A short plain-text comment on a post or an answer (commentable_type post|answer). */
#[Table('community_comments')]
#[Fillable(['commentable_type', 'commentable_id', 'post_id', 'user_id', 'body', 'edited_at', 'hidden_at', 'hidden_reason'])]
class Comment extends Model
{
    use Hideable, SoftDeletes;

    public const TARGETS = ['post', 'answer'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'hidden_at' => 'datetime'];
    }
}
