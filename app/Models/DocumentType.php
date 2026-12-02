<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A document a BL of this category needs (or may have): the checklist line. */
#[Fillable(['bl_category_id', 'name', 'is_required', 'sort', 'is_active', 'source'])]
class DocumentType extends Model
{
    /** @return BelongsTo<BlCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlCategory::class, 'bl_category_id');
    }

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];
    }
}
