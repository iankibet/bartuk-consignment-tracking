<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A preset charge of a BL category: payee, name, default amount and currency.
 * Picking it on a BL pre-fills the charge; the amount can still be changed there.
 */
#[Fillable(['bl_category_id', 'authority', 'name', 'amount', 'currency', 'is_active', 'source', 'created_by'])]
class ChargeTemplate extends Model
{
    /** @return BelongsTo<BlCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlCategory::class, 'bl_category_id');
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'is_active' => 'boolean'];
    }
}
