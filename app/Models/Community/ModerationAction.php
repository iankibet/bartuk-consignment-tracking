<?php

namespace App\Models\Community;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in the moderation audit trail. A null actor means the system acted (e.g. auto-hide). */
#[Table('community_moderation_actions')]
#[Fillable(['actor_id', 'action', 'target_type', 'target_id', 'space_id', 'subject_user_id', 'reason', 'meta'])]
class ModerationAction extends Model
{
    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
