<?php

namespace App\Streams\Ops;

use App\Enums\BlStatus;
use App\Enums\ContainerStatus;
use App\Models\Bl;
use App\Models\Container;
use App\Models\Issue;
use App\Services\ChargeClock;
use App\Services\LoadingQueue;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

/**
 * The back-office dashboard: open BLs by stage, what's arriving, what's
 * cleared for loading, and containers whose storage/remarshalling charges
 * are running or about to start.
 */
#[Permission('dashboard')]
class DashboardStream extends Stream
{
    /** @return array<string, mixed> */
    #[Permission('dashboard.view')]
    public function summary(): array
    {
        $user = auth()->user();
        $today = now()->toDateString();
        $soon = now()->addDays((int) (ChargeClock::current()->settings['alert_days_before'] ?? 2))->toDateString();
        $openBls = Bl::query()->visibleTo($user)->where('status', '!=', BlStatus::Closed->value);
        $byStatus = (clone $openBls)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'status' => 'success',
            'open_bls' => (clone $openBls)->count(),
            'stages' => collect(BlStatus::cases())
                ->reject(fn (BlStatus $s) => $s === BlStatus::Closed)
                ->map(fn (BlStatus $s) => ['status' => $s->value, 'label' => $s->label(), 'count' => (int) ($byStatus[$s->value] ?? 0)])
                ->values(),
            'arriving_7_days' => $this->arrivingQuery()->count(),
            'loadable' => LoadingQueue::loadable($user)->count(),
            'marked_ready' => LoadingQueue::loadable($user)->where('containers.status', ContainerStatus::ReadyToLoad->value)->count(),
            'storage_running' => $this->charging()->where('storage_starts_on', '<=', $today)->count(),
            'storage_soon' => $this->charging()->where('storage_starts_on', '>', $today)->where('storage_starts_on', '<=', $soon)->count(),
            'open_holds' => Issue::query()->where('status', 'open')->where('kind', 'hold')->whereHas('bl', fn ($q) => $q->visibleTo($user))->count(),
            'open_issues' => Issue::query()->where('status', 'open')->whereHas('bl', fn ($q) => $q->visibleTo($user))->count(),
            'alert_days' => (int) (ChargeClock::current()->settings['alert_days_before'] ?? 2),
        ];
    }

    /** Containers still on the ground whose storage or remarshalling starts within the warning window (or has started). */
    #[Permission('dashboard.view')]
    public function charges(): Response
    {
        $soon = now()->addDays((int) (ChargeClock::current()->settings['alert_days_before'] ?? 2))->toDateString();

        return $this->charging()
            ->where(fn ($q) => $q->where('storage_starts_on', '<=', $soon)->orWhere('remarshalling_starts_on', '<=', $soon))
            ->join('bls', 'bls.id', '=', 'containers.bl_id')
            ->leftJoin('clients', 'clients.id', '=', 'bls.client_id')
            ->select(['containers.*', 'bls.bl_number', 'clients.name as client'])
            ->selectRaw('CASE WHEN containers.remarshalling_starts_on IS NOT NULL AND (containers.storage_starts_on IS NULL OR containers.remarshalling_starts_on < containers.storage_starts_on) THEN containers.remarshalling_starts_on ELSE containers.storage_starts_on END as first_charge_on')
            ->with('bl:id,clearance_route,remarshalling_free_days,storage_free_days')
            ->orderBy('first_charge_on')
            ->tableResponse(['containers.container_number', 'bls.bl_number', 'clients.name']);
    }

    /** BLs whose vessel is due in the next 7 days and hasn't arrived. */
    #[Permission('dashboard.view')]
    public function arriving(): Response
    {
        return $this->arrivingQuery()
            ->leftJoin('clients', 'clients.id', '=', 'bls.client_id')
            ->select(['bls.id', 'bls.bl_number', 'bls.status', 'bls.voyage_id', 'bls.eta_override', 'clients.name as client', 'voyages.vessel_name', 'voyages.voyage_number'])
            ->withCount('containers')
            ->orderByRaw('COALESCE(bls.eta_override, voyages.eta)')
            ->tableResponse(['bls.bl_number', 'clients.name', 'voyages.vessel_name']);
    }

    /** Open holds and issues, oldest first. */
    #[Permission('dashboard.view')]
    public function attention(): Response
    {
        return Issue::query()
            ->where('issues.status', 'open')
            ->whereHas('bl', fn ($q) => $q->visibleTo(auth()->user()))
            ->join('bls', 'bls.id', '=', 'issues.bl_id')
            ->leftJoin('clients', 'clients.id', '=', 'bls.client_id')
            ->select(['issues.id', 'issues.bl_id', 'issues.kind', 'issues.title', 'issues.raised_at', 'bls.bl_number', 'clients.name as client'])
            ->orderByRaw("issues.kind = 'hold' desc")->orderBy('issues.raised_at')
            ->tableResponse(['issues.title', 'bls.bl_number', 'clients.name']);
    }

    /** @return Builder<Container> containers on the ground that can run up charges */
    private function charging(): Builder
    {
        return Container::query()
            ->visibleTo(auth()->user())
            ->whereNotIn('containers.status', array_map(fn (ContainerStatus $s) => $s->value, [...ChargeClock::OUT_STATUSES, ContainerStatus::OnVessel]));
    }

    /** @return Builder<Bl> */
    private function arrivingQuery(): Builder
    {
        $eta = 'COALESCE(bls.eta_override, voyages.eta)';

        return Bl::query()->visibleTo(auth()->user())
            ->join('voyages', 'voyages.id', '=', 'bls.voyage_id')
            ->where('bls.status', '!=', BlStatus::Closed->value)
            ->whereNull('voyages.ata')
            ->whereRaw("{$eta} <= ?", [now()->addDays(7)->toDateString()])
            ->whereRaw("{$eta} >= ?", [now()->subDays(3)->toDateString()]); // a little overdue still shows
    }
}
