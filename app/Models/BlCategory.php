<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of consignment (e.g. Steel, Foodstuffs) with its usual charges. */
#[Fillable(['name', 'description', 'is_active'])]
class BlCategory extends Model
{
    /** @return HasMany<ChargeTemplate, $this> */
    public function chargeTemplates(): HasMany
    {
        return $this->hasMany(ChargeTemplate::class);
    }

    /** @return HasMany<DocumentType, $this> */
    public function documentTypes(): HasMany
    {
        return $this->hasMany(DocumentType::class);
    }

    /** @return HasMany<Bl, $this> */
    public function bls(): HasMany
    {
        return $this->hasMany(Bl::class);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
