<?php

namespace App\Models;

use App\Enums\Authority;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['bl_id', 'authority', 'released_at', 'reference', 'notes', 'recorded_by'])]
class AuthorityRelease extends Model
{
    protected $appends = ['authority_label'];

    /** @return BelongsTo<Bl, $this> */
    public function bl(): BelongsTo
    {
        return $this->belongsTo(Bl::class);
    }

    protected function authorityLabel(): Attribute
    {
        return Attribute::get(fn () => $this->authority?->label());
    }

    protected function casts(): array
    {
        return ['authority' => Authority::class, 'released_at' => 'date:Y-m-d'];
    }
}
