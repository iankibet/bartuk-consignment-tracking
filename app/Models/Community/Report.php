<?php

namespace App\Models\Community;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member flagging a post, answer or comment for moderators to review. */
#[Table('community_reports')]
#[Fillable(['user_id', 'reportable_type', 'reportable_id', 'post_id', 'space_id', 'reason', 'note', 'status', 'resolution', 'resolved_by', 'resolved_at'])]
class Report extends Model
{
    public const TARGETS = ['post', 'answer', 'comment'];

    public const REASONS = [
        'spam' => 'Spam or advertising',
        'unkind' => 'Unkind, harassing or hateful',
        'off_topic' => 'Off topic for this space',
        'unsafe' => 'Unsafe or harmful',
        'other' => 'Something else',
    ];

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class)->withTrashed();
    }

    /** @return BelongsTo<Space, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
