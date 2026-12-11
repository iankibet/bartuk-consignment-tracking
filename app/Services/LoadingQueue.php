<?php

namespace App\Services;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The FIFO loading queue, per BL.
 *
 * A container is "on the ground" when it is at the ICD / CFS (or discharged at
 * Mombasa, for direct clearance) or already marked ready. It may load when:
 *   - its BL is released by all required authorities,
 *   - its BL's KPA charges are paid and it has no unpaid KPA charge of its own,
 *   - there is no open hold on it or on its BL.
 * Within each BL, loadable containers are numbered by arrival (ICD/CFS
 * arrival, or discharge for direct clearance). The order is guidance for
 * staff and the daily report; it isn't enforced.
 */
class LoadingQueue
{
    /** Arrival used for FIFO and waiting days. */
    public const ARRIVAL = 'COALESCE(containers.arrived_icd_at, containers.discharged_at)';

    /** Containers on the ground (any clearance state), joined with their BL and client. */
    public static function onGround(?User $user): Builder
    {
        $route = 'COALESCE(containers.clearance_route, bls.clearance_route)';

        return Container::query()
            ->visibleTo($user)
            ->join('bls', 'bls.id', '=', 'containers.bl_id')
            ->leftJoin('clients', 'clients.id', '=', 'bls.client_id')
            ->whereRaw("{$route} is not null")
            ->where(function (Builder $q) use ($route): void {
                $q->whereIn('containers.status', [ContainerStatus::AtIcd->value, ContainerStatus::AtCfs->value, ContainerStatus::ReadyToLoad->value])
                    ->orWhere(fn (Builder $q) => $q->where('containers.status', ContainerStatus::Discharged->value)->whereRaw("{$route} = 'direct'"));
            });
    }

    /**
     * One BL's loadable containers in arrival order, for system use (the
     * daily report) where there is no signed-in user to scope by.
     *
     * @return Collection<int, Container>
     */
    public static function forBl(int $blId): Collection
    {
        $route = 'COALESCE(containers.clearance_route, bls.clearance_route)';

        return Container::query()
            ->join('bls', 'bls.id', '=', 'containers.bl_id')
            ->where('containers.bl_id', $blId)
            ->whereRaw("{$route} is not null")
            ->where(function (Builder $q) use ($route): void {
                $q->whereIn('containers.status', [ContainerStatus::AtIcd->value, ContainerStatus::AtCfs->value, ContainerStatus::ReadyToLoad->value])
                    ->orWhere(fn (Builder $q) => $q->where('containers.status', ContainerStatus::Discharged->value)->whereRaw("{$route} = 'direct'"));
            })
            ->whereNotNull('bls.released_at')
            ->where('bls.kpa_charges_status', 'paid')
            ->whereNotExists(self::unpaidKpaOnContainer())
            ->whereNotExists(self::openHold())
            ->orderByRaw(self::ARRIVAL)->orderBy('containers.id')
            ->get(['containers.*', DB::raw(self::ARRIVAL.' as arrived_on')]);
    }

    /** Containers that may load now (ready or not yet marked). */
    public static function loadable(?User $user): Builder
    {
        return self::withClearance(self::onGround($user));
    }

    /** @return array<string, string> */
    public static function clearanceBlockers(Container $container, User $user): array
    {
        $clearance = Container::query()->visibleTo($user)
            ->join('bls', 'bls.id', '=', 'containers.bl_id')
            ->whereKey($container->id)
            ->select('bls.released_at', 'bls.kpa_charges_status')
            ->selectRaw(self::unpaidKpaCountSql().' as unpaid_container_kpa')
            ->selectRaw(self::openHoldCountSql().' as open_holds')
            ->toBase()->first();

        if (! $clearance) {
            return ['release' => 'BL clearance could not be verified.'];
        }

        $blockers = [];
        if (! $clearance->released_at) {
            $blockers['release'] = 'Record all required authority releases.';
        }
        if ($clearance->kpa_charges_status !== 'paid' || $clearance->unpaid_container_kpa > 0) {
            $blockers['kpa'] = $clearance->kpa_charges_status === 'not_assessed'
                ? 'No KPA charge is recorded. Add the charge and record its payment once confirmed.'
                : 'KPA charges are still unpaid. Record the outstanding payments once confirmed.';
        }
        if ($clearance->open_holds > 0) {
            $blockers['hold'] = 'There is an open hold. Resolve it once the hold has been lifted.';
        }

        return $blockers;
    }

    private static function withClearance(Builder $query): Builder
    {
        return $query->whereNotNull('bls.released_at')
            ->where('bls.kpa_charges_status', 'paid')
            ->whereNotExists(self::unpaidKpaOnContainer())
            ->whereNotExists(self::openHold());
    }

    /** On the ground but not loadable yet. */
    public static function waiting(?User $user): Builder
    {
        return self::onGround($user)->where(function (Builder $q): void {
            $q->whereNull('bls.released_at')
                ->orWhere('bls.kpa_charges_status', '!=', 'paid')
                ->orWhereExists(self::unpaidKpaOnContainer())
                ->orWhereExists(self::openHold());
        });
    }

    /**
     * Columns for a queue listing: position within the BL (#1 loads first),
     * arrival and days waiting, plus BL/client details.
     *
     * @return array<int, mixed>
     */
    public static function columns(): array
    {
        $arrival = self::ARRIVAL;

        return [
            'containers.*',
            'bls.bl_number', 'bls.released_at as bl_released_at', 'bls.kpa_charges_status',
            'clients.name as client',
            DB::raw("{$arrival} as arrived_on"),
            DB::raw("ROW_NUMBER() OVER (PARTITION BY containers.bl_id ORDER BY {$arrival}, containers.id) as queue_position"),
            DB::raw(self::openHoldCountSql().' as open_holds'),
            DB::raw(self::unpaidKpaCountSql().' as unpaid_container_kpa'),
        ];
    }

    private static function unpaidKpaOnContainer(): \Closure
    {
        return fn (QueryBuilder $q) => $q->from('bl_charges')
            ->whereColumn('bl_charges.container_id', 'containers.id')
            ->where('bl_charges.authority', 'kpa')
            ->where('bl_charges.status', '!=', 'paid');
    }

    private static function openHold(): \Closure
    {
        return fn (QueryBuilder $q) => $q->from('issues')
            ->whereColumn('issues.bl_id', 'containers.bl_id')
            ->where('issues.kind', 'hold')
            ->where('issues.status', 'open')
            ->where(fn (QueryBuilder $q) => $q->whereNull('issues.container_id')->orWhereColumn('issues.container_id', 'containers.id'));
    }

    private static function openHoldCountSql(): string
    {
        return "(SELECT COUNT(*) FROM issues WHERE issues.bl_id = containers.bl_id AND issues.kind = 'hold' AND issues.status = 'open'"
            .' AND (issues.container_id IS NULL OR issues.container_id = containers.id))';
    }

    private static function unpaidKpaCountSql(): string
    {
        return "(SELECT COUNT(*) FROM bl_charges WHERE bl_charges.container_id = containers.id AND bl_charges.authority = 'kpa' AND bl_charges.status != 'paid')";
    }
}
