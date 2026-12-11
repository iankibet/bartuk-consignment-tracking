<?php

namespace App\Services;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Models\ContainerMovement;
use App\Models\StatusEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class ContainerOverview
{
    private const CURRENT_STATUS = <<<'SQL'
        case
            when departure.id is not null and departure.arrived_at is null
                then case when containers.status = 'delivered' then 'empty_return_in_transit' else 'in_transit' end
            when departure.arrived_at is not null and departure.purpose = 'yard_transfer' then 'at_yard'
            else containers.status
        end
        SQL;

    private const CURRENT_LOCATION = <<<'SQL'
        case
            when departure.id is not null and departure.arrived_at is null then 'On the road'
            when arrived_site.id is not null or pickup_site.id is not null then coalesce(arrived_site.name, pickup_site.name)
            when containers.status = 'on_vessel' then 'On vessel'
            when containers.status = 'discharged' then 'Mombasa port'
            when containers.status = 'railed_to_icd' then 'On SGR to ICD'
            when containers.status = 'at_icd' then 'ICD'
            when containers.status = 'at_cfs' then coalesce(nullif(bls.cfs_name, ''), 'CFS')
            when containers.status = 'ready_to_load' then
                case coalesce(containers.clearance_route, bls.clearance_route)
                    when 'direct' then 'Mombasa port'
                    when 'cfs' then coalesce(nullif(bls.cfs_name, ''), 'CFS')
                    else 'ICD'
                end
            when containers.status = 'loaded' then 'Departure unconfirmed'
            when containers.status = 'delivered' then 'Factory'
            when containers.status = 'empty_returned' or containers.empty_returned_at is not null then 'Empty returned'
            else 'Location not recorded'
        end
        SQL;

    public static function rows(User $user, string $status, string $location): Builder
    {
        $query = self::locations($user)
            ->leftJoin('clients', 'clients.id', '=', 'bls.client_id')
            ->with(['bl:id,clearance_route', ...Container::TRANSPORT_RELATIONS])
            ->select('containers.*', 'bls.bl_number', 'clients.name as client_name')
            ->selectRaw(self::CURRENT_STATUS.' as tracking_status')
            ->selectRaw(self::CURRENT_LOCATION.' as current_location')
            ->addSelect(['last_update_at' => StatusEvent::query()
                ->select('occurred_at')
                ->where('subject_type', (new Container)->getMorphClass())
                ->whereColumn('subject_id', 'containers.id')
                ->whereIn('field', ['status', 'transport'])
                ->latest('occurred_at')->limit(1)])
            ->withCasts(['last_update_at' => 'datetime']);

        if ($status !== '') {
            $query->whereRaw('('.self::CURRENT_STATUS.') = ?', [$status]);
        }
        if ($location !== '') {
            $query->whereRaw('('.self::CURRENT_LOCATION.') = ?', [$location]);
        }

        return $query;
    }

    public static function locationOptions(User $user): array
    {
        return self::locations($user)->selectRaw(self::CURRENT_LOCATION.' as name')
            ->distinct()->orderBy('name')->toBase()->get()->pluck('name')->all();
    }

    public static function statuses(): array
    {
        return [
            ...ContainerStatus::options(),
            ['value' => 'in_transit', 'label' => 'In transit'],
            ['value' => 'at_yard', 'label' => 'At storage yard'],
            ['value' => 'empty_return_in_transit', 'label' => 'Empty return in transit'],
        ];
    }

    private static function locations(User $user): Builder
    {
        $latestDeparture = ContainerMovement::query()
            ->select('id')->whereColumn('container_id', 'containers.id')->whereNotNull('departed_at')->latest('id')->limit(1);
        $plannedPickup = ContainerMovement::query()
            ->select('origin_id')->whereColumn('container_id', 'containers.id')->open()->whereNull('departed_at')->latest('id')->limit(1);

        // Once a container has departed, only a confirmed arrival can put it at a named site.
        return Container::query()->visibleTo($user)
            ->join('bls', 'bls.id', '=', 'containers.bl_id')
            ->leftJoin('container_movements as departure', fn (JoinClause $join) => $join->where('departure.id', '=', $latestDeparture))
            ->leftJoin('transport_locations as arrived_site', fn (JoinClause $join) => $join
                ->on('arrived_site.id', '=', 'departure.destination_id')->whereNotNull('departure.arrived_at'))
            ->leftJoin('transport_locations as pickup_site', fn (JoinClause $join) => $join
                ->whereNull('departure.id')->where('pickup_site.id', '=', $plannedPickup));
    }
}
