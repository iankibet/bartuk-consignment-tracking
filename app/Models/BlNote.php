<?php

namespace App\Models;

use App\Models\Concerns\VisibleToClient;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An internal note for the BL's operations team. */
#[Fillable(['body', 'author_id'])]
class BlNote extends Model
{
    use VisibleToClient;

    /** @return BelongsTo<Bl, $this> */
    public function bl(): BelongsTo
    {
        return $this->belongsTo(Bl::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    protected function clientRelation(): string
    {
        return 'bl';
    }

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }
}
