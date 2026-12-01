<?php

namespace App\Models;

use App\Enums\ClearanceRoute;
use App\Enums\ContainerStatus;
use App\Models\Concerns\VisibleToClient;
use App\Services\ChargeClock;
use Database\Factories\ContainerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * One container under a BL. Visible to a client login through its BL.
 */
#[Fillable([
    'bl_id', 'container_number', 'size_type', 'seal_number', 'gross_weight_kg', 'clearance_route',
    'discharged_at', 'railed_at', 'arrived_icd_at', 'remarshalling_free_days', 'storage_free_days',
    'ready_for_loading_at', 'loaded_at', 'delivered_at', 'empty_returned_at', 'notes',
])]
class Container extends Model
{
    /** @use HasFactory<ContainerFactory> */
    use HasFactory, VisibleToClient;

    /** Date columns that are tracked in the history when edited. */
    public const TRACKED_DATES = [
        'discharged_at', 'railed_at', 'arrived_icd_at', 'ready_for_loading_at',
        'loaded_at', 'delivered_at', 'empty_returned_at',
    ];

    protected $appends = ['status_label', 'location', 'route', 'charges'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'on_vessel'];

    /** Fields the charge start dates depend on. */
    public const CHARGE_INPUTS = ['arrived_icd_at', 'discharged_at', 'remarshalling_free_days', 'storage_free_days', 'clearance_route', 'bl_id'];

    protected static function booted(): void
    {
        // keep remarshalling/storage start dates in step with arrival and free days
        static::saving(function (Container $container): void {
            if (! $container->exists || $container->isDirty(self::CHARGE_INPUTS)) {
                ChargeClock::current()->apply($container);
            }
        });
    }

    public function clientRelation(): ?string
    {
        return 'bl';
    }

    /** @return BelongsTo<Bl, $this> */
    public function bl(): BelongsTo
    {
        return $this->belongsTo(Bl::class);
    }

    /** @return MorphMany<StatusEvent, $this> */
    public function statusEvents(): MorphMany
    {
        return $this->morphMany(StatusEvent::class, 'subject')->latest('occurred_at')->latest('id');
    }

    /** The route that applies: the container's own, else its BL's. */
    public function effectiveRoute(): ClearanceRoute
    {
        return ClearanceRoute::tryFrom((string) $this->clearance_route)
            ?? $this->bl?->clearance_route
            ?? ClearanceRoute::Icd;
    }

    protected function route(): Attribute
    {
        return Attribute::get(fn () => $this->effectiveRoute()->value);
    }

    /**
     * Remarshalling and storage: when each starts and how it stands today
     * (none / free / due_soon / running).
     */
    protected function charges(): Attribute
    {
        return Attribute::get(function () {
            $clock = ChargeClock::current();

            return collect(['remarshalling', 'storage'])->mapWithKeys(fn (string $type) => [$type => [
                'starts_on' => $this->{"{$type}_starts_on"}?->format('Y-m-d'),
                'state' => $clock->state($this, $this->{"{$type}_starts_on"}),
            ]])->all();
        });
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->status?->label());
    }

    protected function location(): Attribute
    {
        return Attribute::get(fn () => $this->status?->location($this->effectiveRoute()));
    }

    /**
     * Move the container to a status, stamp that status's date (keeping one
     * already entered unless $overwriteDate) and record it in the history.
     */
    public function changeStatus(ContainerStatus $to, Carbon $occurredAt, ?User $by = null, ?string $remarks = null, bool $overwriteDate = true): StatusEvent
    {
        $from = $this->status;
        $this->status = $to;

        if (($column = $to->dateColumn()) && ($overwriteDate || ! $this->{$column})) {
            $this->{$column} = $occurredAt->toDateString();
        }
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
            'status' => ContainerStatus::class,
            'gross_weight_kg' => 'decimal:2',
            'discharged_at' => 'date:Y-m-d',
            'railed_at' => 'date:Y-m-d',
            'arrived_icd_at' => 'date:Y-m-d',
            'ready_for_loading_at' => 'date:Y-m-d',
            'loaded_at' => 'date:Y-m-d',
            'delivered_at' => 'date:Y-m-d',
            'empty_returned_at' => 'date:Y-m-d',
            'remarshalling_free_days' => 'integer',
            'storage_free_days' => 'integer',
            'remarshalling_starts_on' => 'date:Y-m-d',
            'storage_starts_on' => 'date:Y-m-d',
            'remarshalling_alerted_for' => 'date:Y-m-d',
            'storage_alerted_for' => 'date:Y-m-d',
        ];
    }
}
