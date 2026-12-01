<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'default_free_days', 'is_active'])]
class ShippingLine extends Model
{
    /** @return HasMany<Voyage, $this> */
    public function voyages(): HasMany
    {
        return $this->hasMany(Voyage::class);
    }

    /** @return HasMany<Bl, $this> */
    public function bls(): HasMany
    {
        return $this->hasMany(Bl::class);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'default_free_days' => 'integer'];
    }
}
