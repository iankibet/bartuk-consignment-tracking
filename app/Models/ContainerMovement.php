<?php

namespace App\Models;

use App\Enums\ContainerTripPurpose;
use App\Models\Concerns\VisibleToClient;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['truck_id', 'origin_id', 'destination_id', 'purpose', 'driver', 'eta_at', 'loaded_at', 'departed_at', 'arrived_at', 'cancelled_at', 'dispatch_note'])]
class ContainerMovement extends Model
{
    use VisibleToClient;

    public function clientRelation(): string
    {
        return 'container';
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    public function truck(): BelongsTo
    {
        return $this->belongsTo(Truck::class);
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(TransportLocation::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(TransportLocation::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('arrived_at')->whereNull('cancelled_at');
    }

    public function scopeTravelled(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNotNull('departed_at')->orWhereNotNull('arrived_at'));
    }

    public function tripPurpose(): ?ContainerTripPurpose
    {
        return $this->purpose ?? collect(ContainerTripPurpose::cases())
            ->first(fn (ContainerTripPurpose $purpose) => $purpose->destinationRole() === $this->destination?->type);
    }

    public function state(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->arrived_at !== null => 'arrived',
            $this->departed_at !== null => 'in_transit',
            default => 'assigned',
        };
    }

    protected function casts(): array
    {
        return [
            'purpose' => ContainerTripPurpose::class,
            'eta_at' => 'datetime',
            'loaded_at' => 'datetime',
            'departed_at' => 'datetime',
            'arrived_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
