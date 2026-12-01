<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A charge on a BL (KPA, shipping line, CFS...), optionally for one container. */
#[Fillable(['bl_id', 'container_id', 'charge_template_id', 'authority', 'description', 'amount', 'currency', 'status', 'paid_at', 'receipt_number', 'recorded_by'])]
class BlCharge extends Model
{
    public const PAYEES = [
        'kpa' => 'KPA',
        'shipping_line' => 'Shipping line',
        'kra' => 'KRA',
        'kebs' => 'KEBS',
        'port_health' => 'Port Health',
        'cfs' => 'CFS',
        'other' => 'Other',
    ];

    /** @return BelongsTo<Bl, $this> */
    public function bl(): BelongsTo
    {
        return $this->belongsTo(Bl::class);
    }

    /** @return BelongsTo<Container, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'date:Y-m-d'];
    }
}
