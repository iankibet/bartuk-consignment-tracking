<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A vessel call. ETA/ATA live here so one update covers every BL on board.
 */
#[Fillable(['shipping_line_id', 'vessel_name', 'voyage_number', 'port_of_loading', 'eta', 'ata', 'berthed_at'])]
class Voyage extends Model
{
    /** @return BelongsTo<ShippingLine, $this> */
    public function shippingLine(): BelongsTo
    {
        return $this->belongsTo(ShippingLine::class);
    }

    /** @return HasMany<Bl, $this> */
    public function bls(): HasMany
    {
        return $this->hasMany(Bl::class);
    }

    public function label(): string
    {
        return "{$this->vessel_name} / {$this->voyage_number}";
    }

    protected function casts(): array
    {
        return ['eta' => 'date:Y-m-d', 'ata' => 'date:Y-m-d', 'berthed_at' => 'datetime'];
    }
}
