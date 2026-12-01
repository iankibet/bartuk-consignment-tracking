<?php

namespace App\Models\Community;

use App\Models\Community\Concerns\Hideable;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An answer to a question, or a reply to any other post. */
#[Table('community_answers')]
#[Fillable(['post_id', 'user_id', 'body_html', 'body_text', 'edited_at', 'hidden_at', 'hidden_reason'])]
class Answer extends Model
{
    use Hideable, SoftDeletes;

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'hidden_at' => 'datetime', 'score' => 'integer'];
    }
}
