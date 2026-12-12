<?php

namespace App\Services;

use App\Enums\ClearanceRoute;
use App\Enums\ContainerStatus;
use App\Enums\ContainerTripPurpose as Purpose;
use App\Enums\TransportLocationType as LocationType;
use App\Models\Container;
use App\Models\ContainerMovement;
use App\Models\TransportLocation;
use App\Models\Truck;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContainerTransport
{
    public static function pickupType(Container $container): LocationType
    {
        if ($container->status === ContainerStatus::Delivered) {
            return LocationType::ClientSite;
        }

        return match ($container->effectiveRoute()) {
            ClearanceRoute::Icd => LocationType::Icd,
            ClearanceRoute::Cfs => LocationType::Cfs,
            ClearanceRoute::Direct => LocationType::Port,
        };
    }

    public static function pickups(Container $container, ?int $assignedId = null): Builder
    {
        if ($last = $container->latestJourney) {
            return TransportLocation::query()->whereKey($last->destination_id);
        }

        $query = TransportLocation::query()->withRoles(self::pickupType($container))
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $assignedId));
        if ($container->bl->pickup_location_id && ! $container->clearance_route && $container->status !== ContainerStatus::Delivered) {
            $query->where(fn (Builder $query) => $query->whereKey($container->bl->pickup_location_id)->orWhere('id', $assignedId));
        }

        return $query;
    }

    /** @return list<Purpose> */
    public static function purposesFor(Container $container): array
    {
        return $container->status === ContainerStatus::Delivered
            ? [Purpose::EmptyReturn]
            : [Purpose::Delivery, Purpose::YardTransfer];
    }

    public static function destinations(Container $container, ?int $assignedId = null, ?Purpose $purpose = null): Builder
    {
        $purposes = $purpose ? [$purpose] : self::purposesFor($container);

        return TransportLocation::query()
            ->withRoles(...array_map(fn (Purpose $purpose) => $purpose->destinationRole(), $purposes))
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $assignedId));
    }

    public static function allowsManualStatus(Container $container, ContainerStatus $to): bool
    {
        if ($to === ContainerStatus::Closed) {
            return $container->status === ContainerStatus::EmptyReturned && $container->interchangeFiles()->exists();
        }
        if (in_array($to, [ContainerStatus::Loaded, ContainerStatus::EmptyReturned], true)) {
            return false;
        }
        if ($container->latestJourney) {
            return false;
        }
        if (! $container->openMovement) {
            return true;
        }

        return in_array($container->status, [ContainerStatus::Discharged, ContainerStatus::AtIcd, ContainerStatus::AtCfs, ContainerStatus::ReadyToLoad], true)
            && $to === ContainerStatus::ReadyToLoad;
    }

    /** @return array<string, string> */
    public static function assignmentBlockers(Container $container, User $user): array
    {
        if (in_array($container->status, [ContainerStatus::EmptyReturned, ContainerStatus::Closed], true)) {
            return ['finished' => 'This container has finished its journey.'];
        }
        if ($container->latestJourney || $container->status === ContainerStatus::Delivered) {
            return [];
        }

        $blockers = LoadingQueue::clearanceBlockers($container, $user);
        if ($container->clearanceRoute() === null) {
            return ['pickup_location' => 'Choose the pickup point in BL Clearance.'] + $blockers;
        }
        if ($container->status !== ContainerStatus::Loaded && ! LoadingQueue::onGround($user)->whereKey($container->id)->exists()) {
            $blockers = ['pickup_status' => 'Record the container’s arrival at the pickup point.'] + $blockers;
        }

        return $blockers;
    }

    private static function assignmentBlocker(Container $container, User $user): ?string
    {
        return array_values(self::assignmentBlockers($container, $user))[0] ?? null;
    }

    public static function assign(Container $container, array $data, User $user): ContainerMovement
    {
        $blocker = self::assignmentBlocker($container, $user);
        self::require($blocker === null, 'container_id', $blocker ?? '');
        self::require(! $container->openMovement, 'container_id', 'This container already has an open movement.');

        $movement = $container->movements()->make();
        self::saveAssignment($container, $movement, $data);

        return $movement;
    }

    public static function saveAssignment(Container $container, ContainerMovement $movement, array $data): void
    {
        $origin = self::pickups($container, $movement->origin_id)->lockForUpdate()->find($data['origin_id']);
        $destination = self::destinations($container, $movement->destination_id)->lockForUpdate()->find($data['destination_id']);
        self::require($origin !== null, 'origin_id', 'Select a valid pickup location for this container.');
        self::require($destination !== null, 'destination_id', 'Select a valid destination for this container.');
        self::require((int) $data['origin_id'] !== (int) $data['destination_id'], 'destination_id', 'Choose a destination different from the pickup site.');

        $eligible = array_values(array_filter(self::purposesFor($container), fn (Purpose $purpose) => $destination->hasRole($purpose->destinationRole())));
        $purpose = isset($data['purpose']) ? Purpose::from($data['purpose']) : $movement->purpose;
        $purpose ??= count($eligible) === 1 ? $eligible[0] : null;
        self::require($purpose !== null && in_array($purpose, $eligible, true), 'purpose', 'Select a trip purpose that matches the destination.');

        $truck = Truck::query()->where('is_active', true)->lockForUpdate()->find($data['truck_id']);
        self::require($truck !== null || (int) $data['truck_id'] === $movement->truck_id, 'truck_id', 'Select an active truck.');

        $movement->fill([...$data, 'purpose' => $purpose])->save();
    }

    public static function load(Container $container, ?ContainerMovement $movement, Carbon $time, User $user, ?string $remarks = null): void
    {
        self::require($movement !== null && $movement->state() === 'assigned', 'status', 'Assign a truck before recording loading.');
        self::require($movement->loaded_at === null, 'occurred_at', 'Loading is already recorded for this movement.');
        self::checkPickup($container, $movement, $user);

        $lastArrival = $container->latestJourney?->arrived_at;
        self::require(! $lastArrival || $time->gte($lastArrival), 'occurred_at', 'Loading must be at or after the previous arrival.');
        self::require(! $container->delivered_at || $time->gte($container->delivered_at), 'occurred_at', 'Loading must be at or after the delivery date.');
        if (! $container->latestJourney && $container->status !== ContainerStatus::Delivered) {
            $onGroundAt = ChargeClock::arrivalOf($container);
            self::require(! $onGroundAt || $time->gte($onGroundAt), 'occurred_at', 'Loading must be at or after the pickup arrival date.');
        }

        $movement->update(['loaded_at' => $time]);
        if (! in_array($container->status, [ContainerStatus::Loaded, ContainerStatus::Delivered], true)) {
            $container->changeStatus(ContainerStatus::Loaded, $time, $user, $remarks);
        } elseif ($container->status === ContainerStatus::Loaded && ! $container->latestJourney) {
            $container->update(['loaded_at' => $time->toDateString()]);
        }
        self::logMilestone($container, $time, $user, "Loaded on {$movement->truck->registration} at {$movement->origin->name}");
    }

    public static function depart(Container $container, ContainerMovement $movement, Carbon $time, User $user): void
    {
        self::require($movement->state() === 'assigned', 'occurred_at', 'Departure can only be recorded for an assigned movement.');
        self::require($movement->loaded_at !== null, 'occurred_at', 'Record loading before departure.');
        self::require($time->gte($movement->loaded_at), 'occurred_at', 'Departure must be at or after loading.');
        self::checkPickup($container, $movement, $user);

        $movement->update(['departed_at' => $time]);
        self::logMilestone($container, $time, $user, "Departed {$movement->origin->name} for {$movement->destination->name}");
    }

    private static function checkPickup(Container $container, ContainerMovement $movement, User $user): void
    {
        $blocker = self::assignmentBlocker($container, $user);
        self::require($blocker === null, 'occurred_at', $blocker ?? '');
        self::require(self::pickups($container, $movement->origin_id)->whereKey($movement->origin_id)->exists()
            && self::destinations($container, $movement->destination_id, $movement->tripPurpose())->whereKey($movement->destination_id)->exists(),
            'occurred_at', 'Review the pickup and destination before loading or departure.');
    }

    public static function arrive(Container $container, ContainerMovement $movement, Carbon $time, User $user, bool $confirm = false): void
    {
        if ($confirm && $movement->state() === 'assigned') {
            self::require($time->gte($movement->loaded_at ?? $movement->created_at), 'occurred_at', 'Arrival must be at or after loading or truck assignment.');
            if (! $movement->loaded_at) {
                // Earlier assignments can be completed once staff confirm the trip took place.
                self::load($container, $movement, $time, $user);
            }
        } else {
            self::require($movement->state() === 'in_transit', 'occurred_at', 'Record departure before arrival.');
            self::require($time->gte($movement->departed_at), 'occurred_at', 'Arrival must be at or after departure.');
        }

        $movement->update(['arrived_at' => $time]);
        $status = $movement->tripPurpose()?->arrivalStatus();

        if ($status) {
            $container->changeStatus($status, $time, $user);
        }
        self::logMilestone($container, $time, $user, "Arrived at {$movement->destination->name}");
    }

    public static function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private static function logMilestone(Container $container, Carbon $time, User $user, string $description): void
    {
        $container->statusEvents()->create([
            'field' => 'transport',
            'to_value' => Str::limit($description, 255),
            'occurred_at' => $time,
            'recorded_by' => $user->id,
        ]);
    }
}
