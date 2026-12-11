<?php

namespace App\Models;

use App\Enums\BlStatus;
use App\Enums\ClearanceRoute;
use App\Models\Concerns\VisibleToClient;
use Database\Factories\BlFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A Bill of Lading (or air waybill) allocated to us by a client.
 * Always query through ->visibleTo($user) so client logins only see their own.
 */
#[Fillable([
    'bl_number', 'client_id', 'bl_category_id', 'shipping_line_id', 'voyage_id', 'mode', 'clearance_route', 'cfs_name',
    'delivery_location_id', 'pickup_location_id', 'consignee', 'supplier_name', 'goods_description', 'hs_code', 'idf_number', 'entry_number',
    'entry_lodged_at', 'delivery_order_received_at', 'eta_override', 'remarshalling_free_days',
    'storage_free_days', 'allocated_at', 'notes', 'created_by',
])]
class Bl extends Model
{
    /** @use HasFactory<BlFactory> */
    use HasFactory, VisibleToClient;

    protected $appends = ['eta', 'ata', 'status_label', 'clearance_route_label'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => BlStatus::AwaitingDocuments->value,
        'mode' => 'sea',
        'clearance_route' => 'icd',
        'kpa_charges_status' => 'not_assessed',
        'source' => 'manual',
    ];

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function deliveryLocation(): BelongsTo
    {
        return $this->belongsTo(TransportLocation::class, 'delivery_location_id');
    }

    public function pickupLocation(): BelongsTo
    {
        return $this->belongsTo(TransportLocation::class, 'pickup_location_id');
    }

    /** @return BelongsTo<BlCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlCategory::class, 'bl_category_id');
    }

    /** @return BelongsTo<ShippingLine, $this> */
    public function shippingLine(): BelongsTo
    {
        return $this->belongsTo(ShippingLine::class);
    }

    /** @return BelongsTo<Voyage, $this> */
    public function voyage(): BelongsTo
    {
        return $this->belongsTo(Voyage::class);
    }

    /** @return HasMany<Container, $this> */
    public function containers(): HasMany
    {
        return $this->hasMany(Container::class);
    }

    /** @return HasMany<AuthorityRelease, $this> */
    public function authorityReleases(): HasMany
    {
        return $this->hasMany(AuthorityRelease::class);
    }

    /** @return HasMany<BlCharge, $this> */
    public function charges(): HasMany
    {
        return $this->hasMany(BlCharge::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return HasMany<DocumentRequest, $this> */
    public function documentRequests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class);
    }

    /** @return HasMany<Issue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /** @return HasMany<BlNote, $this> */
    public function internalNotes(): HasMany
    {
        return $this->hasMany(BlNote::class);
    }

    /**
     * Recompute the BL's clearance summaries and record changes in its history:
     * released_at (once every required authority has released) and
     * kpa_charges_status (not_assessed / assessed / partially_paid / paid).
     */
    public function refreshClearance(?User $by = null): void
    {
        $releases = $this->authorityReleases()->get();
        $released = $releases->isNotEmpty() && $releases->every(fn (AuthorityRelease $r) => $r->released_at !== null)
            ? $releases->max('released_at')->toDateString()
            : null;

        $kpa = $this->charges()->where('authority', 'kpa')->get();
        $kpaStatus = match (true) {
            $kpa->isEmpty() => 'not_assessed',
            $kpa->every(fn (BlCharge $c) => $c->status === 'paid') => 'paid',
            $kpa->contains(fn (BlCharge $c) => $c->status === 'paid') => 'partially_paid',
            default => 'assessed',
        };

        $before = ['released_at' => $this->released_at?->toDateString(), 'kpa_charges_status' => $this->kpa_charges_status];
        $this->released_at = $released;
        $this->kpa_charges_status = $kpaStatus;
        $this->save();

        foreach (['released_at' => $released, 'kpa_charges_status' => $kpaStatus] as $field => $value) {
            if ($before[$field] !== $value) {
                $this->statusEvents()->create([
                    'field' => $field, 'from_value' => $before[$field], 'to_value' => $value,
                    'occurred_at' => now(), 'recorded_by' => $by?->id,
                ]);
            }
        }
    }

    /** @return MorphMany<StatusEvent, $this> */
    public function statusEvents(): MorphMany
    {
        return $this->morphMany(StatusEvent::class, 'subject')->latest('occurred_at')->latest('id');
    }

    /** Expected arrival: the BL's own date if set, else the voyage's. */
    protected function eta(): Attribute
    {
        return Attribute::get(fn () => ($this->eta_override ?? $this->voyage?->eta)?->format('Y-m-d'));
    }

    protected function ata(): Attribute
    {
        return Attribute::get(fn () => $this->voyage?->ata?->format('Y-m-d'));
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->status?->label());
    }

    protected function clearanceRouteLabel(): Attribute
    {
        return Attribute::get(fn () => $this->clearance_route?->label());
    }

    /**
     * Move the BL to a status and record it in the history. Closing stamps
     * closed_at; moving back out of Closed clears it.
     */
    public function changeStatus(BlStatus $to, Carbon $occurredAt, ?User $by = null, ?string $remarks = null): StatusEvent
    {
        $from = $this->status;
        $this->status = $to;
        $this->closed_at = $to === BlStatus::Closed ? $occurredAt->toDateString() : null;
        $this->save();

        return $this->statusEvents()->create([
            'field' => 'status',
            'from_value' => $from?->value,
            'to_value' => $to->value,
            'occurred_at' => $occurredAt,
            'recorded_by' => $by?->id,
            'remarks' => $remarks,
        ]);
    }

    protected function casts(): array
    {
        return [
            'status' => BlStatus::class,
            'clearance_route' => ClearanceRoute::class,
            'entry_lodged_at' => 'date:Y-m-d',
            'delivery_order_received_at' => 'date:Y-m-d',
            'eta_override' => 'date:Y-m-d',
            'released_at' => 'date:Y-m-d',
            'allocated_at' => 'date:Y-m-d',
            'closed_at' => 'date:Y-m-d',
            'remarshalling_free_days' => 'integer',
            'storage_free_days' => 'integer',
            'last_synced_at' => 'datetime',
            'daily_report_enabled' => 'boolean',
        ];
    }
}
