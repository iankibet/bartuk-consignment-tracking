<?php

namespace App\Streams\Ops;

use App\Enums\Authority;
use App\Enums\ClearanceRoute;
use App\Enums\TransportLocationType;
use App\Models\AuthorityRelease;
use App\Models\Bl;
use App\Models\BlCharge;
use App\Models\ChargeTemplate;
use App\Models\Issue;
use App\Models\TransportLocation;
use App\Services\ChargeClock;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Clearance on a BL: required authority releases, charges (KPA and others)
 * and issues/holds. Staff and admins manage them; client logins see their
 * own BLs' clearance read-only. Every change is kept in the BL's history.
 */
#[Permission('clearance')]
class ClearanceStream extends Stream
{
    /**
     * Releases, KPA summary, open issues and form choices for one BL.
     *
     * @return array<string, mixed>
     */
    #[Permission('clearance.view')]
    public function summary(?int $blId = null): array
    {
        $bl = $this->bl($blId);
        $kpa = $bl->charges()->where('authority', 'kpa')->get();

        return [
            'status' => 'success',
            'released_at' => $bl->released_at?->toDateString(),
            'pickup_location' => $bl->pickupLocation?->only(['id', 'name']),
            'clearance_route_label' => $bl->clearance_route_label,
            'pickup_key' => $bl->pickup_location_id && $bl->clearance_route
                ? $bl->pickup_location_id.':'.($bl->clearance_route === ClearanceRoute::Direct ? 'port' : $bl->clearance_route->value)
                : null,
            'kpa_charges_status' => $bl->kpa_charges_status,
            'kpa_totals' => $kpa->groupBy('currency')->map(fn ($rows) => [
                'assessed' => round((float) $rows->sum('amount'), 2),
                'paid' => round((float) $rows->where('status', 'paid')->sum('amount'), 2),
            ]),
            'releases' => $bl->authorityReleases()->orderBy('id')->get(),
            'open_issues' => $bl->issues()->where('status', 'open')->count(),
            'open_holds' => $bl->issues()->where('status', 'open')->where('kind', 'hold')->count(),
            'options' => [
                'pickups' => auth()->user()->isAllowedTo('clearance.releases')
                    ? TransportLocation::query()->clearancePickups()
                        ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $bl->pickup_location_id))
                        ->orderBy('name')->get(['id', 'name', 'roles'])
                        ->flatMap(fn (TransportLocation $pickup) => collect($pickup->roles)
                            ->map(fn (string $role) => TransportLocationType::from($role))
                            ->filter(fn (TransportLocationType $role) => $role->clearanceRoute() !== null)
                            ->map(fn (TransportLocationType $role) => [
                                'value' => $pickup->id.':'.$role->value,
                                'label' => $pickup->name.' · '.$role->label(),
                            ]))->values()
                    : [],
                'authorities' => Authority::options(),
                'payees' => collect(BlCharge::PAYEES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'kinds' => collect(Issue::KINDS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                // the BL category's preset charges, for the charge dropdown
                'charge_templates' => $bl->bl_category_id
                    ? ChargeTemplate::query()->where('bl_category_id', $bl->bl_category_id)->where('is_active', true)
                        ->orderBy('authority')->orderBy('name')->get(['id', 'authority', 'name', 'amount', 'currency'])
                    : [],
                'category' => $bl->category?->only(['id', 'name']),
                'containers' => $bl->containers()->orderBy('container_number')->get(['id', 'container_number'])
                    ->map(fn ($c) => ['id' => $c->id, 'name' => $c->container_number]),
            ],
        ];
    }

    #[Permission('clearance.releases')]
    public function setPickup(): array
    {
        $data = Validator::validate(request()->all(), [
            'bl_id' => ['required', 'integer'],
            'pickup_location_id' => ['required', 'integer'],
            'pickup_role' => ['nullable', Rule::enum(TransportLocationType::class)],
        ]);

        $bl = DB::transaction(function () use ($data): Bl {
            $user = auth()->user();
            $bl = Bl::query()->visibleTo($user)->lockForUpdate()->findOrFail($data['bl_id']);
            $pickup = TransportLocation::query()->clearancePickups()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $bl->pickup_location_id))
                ->lockForUpdate()->find($data['pickup_location_id']);

            if (! $pickup) {
                throw ValidationException::withMessages(['pickup_location_id' => 'Select an active port, ICD, or CFS.']);
            }

            $roles = collect($pickup->roles)->map(fn (string $role) => TransportLocationType::from($role))
                ->filter(fn (TransportLocationType $role) => $role->clearanceRoute() !== null);
            $selected = isset($data['pickup_role']) ? TransportLocationType::from($data['pickup_role']) : null;
            $selected ??= $roles->count() === 1 ? $roles->first() : null;
            if (! $selected || ! $roles->containsStrict($selected)) {
                throw ValidationException::withMessages(['pickup_location_id' => 'Choose which clearance role applies at this pickup point.']);
            }
            $route = $selected->clearanceRoute();
            $inheriting = $bl->containers()->visibleTo($user)->whereNull('clearance_route');
            if ($route !== $bl->clearance_route && (clone $inheriting)->whereHas('movements')->exists()) {
                throw ValidationException::withMessages(['pickup_location_id' => 'Choose a pickup on the existing route. Transport has already been recorded on this BL.']);
            }

            $bl->update([
                'pickup_location_id' => $pickup->id,
                'clearance_route' => $route,
                'cfs_name' => $route === ClearanceRoute::Cfs ? $pickup->name : null,
            ]);

            if ($bl->wasChanged('clearance_route')) {
                $clock = ChargeClock::current();
                foreach ($inheriting->get() as $container) {
                    $container->setRelation('bl', $bl);
                    $clock->apply($container);
                    $container->saveQuietly();
                }
            }

            ShRepository::storeLog('bl_pickup_set', "Set pickup to {$pickup->name} for BL {$bl->bl_number}", $bl);

            return $bl;
        }, attempts: 3);

        return ['status' => 'success', 'bl' => $bl];
    }

    // ── authority releases ───────────────────────────────────────────

    /**
     * Choose which authorities must release this BL. Rows already recorded
     * for authorities that stay are kept as they are.
     *
     * @return array{status: string, message: string}
     */
    #[Permission('clearance.releases')]
    public function setAuthorities(): array
    {
        $data = Validator::validate(request()->all(), [
            'bl_id' => ['required', 'integer'],
            'authorities' => ['present', 'array'],
            'authorities.*' => [Rule::enum(Authority::class)],
        ]);
        $bl = $this->bl($data['bl_id']);
        $wanted = array_values(array_unique($data['authorities']));

        DB::transaction(function () use ($bl, $wanted): void {
            $bl->authorityReleases()->whereNotIn('authority', $wanted)->delete();
            foreach ($wanted as $authority) {
                $bl->authorityReleases()->firstOrCreate(['authority' => $authority], ['recorded_by' => auth()->id()]);
            }
            $bl->refreshClearance(auth()->user());
        });
        ShRepository::storeLog('bl_authorities_set', "Set required authorities on BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'message' => 'Required authorities saved'];
    }

    /**
     * Record (or clear, with an empty date) one authority's release.
     *
     * @return array{status: string, release: AuthorityRelease}
     */
    #[Permission('clearance.releases')]
    public function recordRelease(?int $id = null): array
    {
        $release = AuthorityRelease::query()->findOrFail($id ?? request()->integer('id'));
        $bl = $this->bl($release->bl_id);
        $data = Validator::validate(request()->all(), [
            'released_at' => ['nullable', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['released_at.before_or_equal' => 'This can\'t be in the future.']);

        DB::transaction(function () use ($release, $bl, $data): void {
            $wasReleased = $release->released_at?->toDateString();
            $release->fill([...$data, 'recorded_by' => auth()->id()])->save();
            $now = $release->released_at?->toDateString();
            if ($wasReleased !== $now) {
                $bl->statusEvents()->create([
                    'field' => 'authority_release',
                    'from_value' => $release->authority->value,
                    'to_value' => $now,
                    'occurred_at' => $now ? Carbon::parse($now)->setTimeFrom(now()) : now(),
                    'recorded_by' => auth()->id(),
                    'remarks' => trim(($data['reference'] ?? '') ? "Ref {$data['reference']}" : '') ?: null,
                ]);
            }
            $bl->refreshClearance(auth()->user());
        });
        ShRepository::storeLog('authority_release_recorded', "{$release->authority->label()} release on BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'release' => $release->fresh()];
    }

    // ── charges ──────────────────────────────────────────────────────

    #[Permission('clearance.view')]
    public function charges(?int $blId = null): Response
    {
        $bl = $this->bl($blId ?? request()->integer('bl_id'));

        return BlCharge::query()
            ->where('bl_charges.bl_id', $bl->id)
            ->leftJoin('containers', 'containers.id', '=', 'bl_charges.container_id')
            ->select(['bl_charges.*', 'containers.container_number'])
            ->tableResponse(['bl_charges.description', 'bl_charges.receipt_number', 'containers.container_number']);
    }

    /** @return array{status: string, charge: BlCharge} */
    #[Permission('clearance.charges')]
    public function saveCharge(): array
    {
        $charge = request()->integer('id') ? BlCharge::query()->findOrFail(request()->integer('id')) : new BlCharge;
        $bl = $this->bl($charge->bl_id ?? request()->integer('bl_id'));

        $data = Validator::validate(request()->all(), [
            'authority' => ['required', Rule::in(array_keys(BlCharge::PAYEES))],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', Rule::in(['KES', 'USD'])],
            'container_id' => ['nullable', 'integer', Rule::exists('containers', 'id')->where('bl_id', $bl->id)],
            'charge_template_id' => ['nullable', 'integer', Rule::exists('charge_templates', 'id')->where('bl_category_id', $bl->bl_category_id)],
            'status' => ['required', Rule::in(['assessed', 'paid'])],
            'paid_at' => [Rule::requiredIf(request()->input('status') === 'paid'), 'nullable', 'date', 'before_or_equal:today'],
            'receipt_number' => ['nullable', 'string', 'max:100'],
        ], [
            'paid_at.required' => 'When was it paid?',
            'container_id.exists' => 'That container is not on this BL.',
            'charge_template_id.exists' => 'That preset belongs to another category.',
        ]);
        if ($data['status'] !== 'paid') {
            $data['paid_at'] = null;
        }

        $charge = DB::transaction(function () use ($charge, $bl, $data): BlCharge {
            $bl = $this->bl($bl->id, lock: true);
            if ($charge->exists) {
                $charge = $bl->charges()->findOrFail($charge->id);
            }
            // a new charge typed on a BL with a category is kept as one of the
            // category's presets, so it is in the list next time (an existing
            // preset's default amount is left alone)
            if (empty($data['charge_template_id']) && $bl->bl_category_id && ! $charge->exists) {
                $data['charge_template_id'] = ChargeTemplate::query()->firstOrCreate(
                    ['bl_category_id' => $bl->bl_category_id, 'authority' => $data['authority'], 'name' => $data['description']],
                    ['amount' => $data['amount'], 'currency' => $data['currency'], 'source' => 'custom', 'created_by' => auth()->id()],
                )->id;
            }
            $charge->fill([...$data, 'bl_id' => $bl->id, 'recorded_by' => auth()->id()])->save();
            $bl->refreshClearance(auth()->user());

            return $charge;
        });
        ShRepository::storeLog('bl_charge_saved', "Saved charge \"{$charge->description}\" on BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'charge' => $charge->fresh()];
    }

    /** @return array{status: string, charge: BlCharge} */
    #[Permission('clearance.charges')]
    public function markChargePaid(): array
    {
        $data = Validator::validate(request()->all(), [
            'id' => ['required', 'integer'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'receipt_number' => ['nullable', 'string', 'max:100'],
        ], ['paid_at.required' => 'When was it paid?']);
        $id = $data['id'];
        unset($data['id']);
        $blId = BlCharge::query()->findOrFail($id)->bl_id;

        $charge = DB::transaction(function () use ($blId, $id, $data): BlCharge {
            $bl = $this->bl($blId, lock: true);
            $charge = $bl->charges()->findOrFail($id);
            if ($charge->status === 'paid') {
                return $charge;
            }

            $charge->update([...$data, 'status' => 'paid', 'recorded_by' => auth()->id()]);
            $bl->refreshClearance(auth()->user());
            ShRepository::storeLog('bl_charge_paid', "Recorded payment for \"{$charge->description}\" on BL {$bl->bl_number}", $bl);

            return $charge;
        });

        return ['status' => 'success', 'charge' => $charge];
    }

    /** @return array{status: string, message: string} */
    #[Permission('clearance.charges')]
    public function deleteCharge(?int $id = null): array
    {
        $charge = BlCharge::query()->findOrFail($id ?? request()->integer('id'));
        $bl = DB::transaction(function () use ($charge): Bl {
            $bl = $this->bl($charge->bl_id, lock: true);
            $bl->charges()->findOrFail($charge->id)->delete();
            $bl->refreshClearance(auth()->user());

            return $bl;
        });
        ShRepository::storeLog('bl_charge_deleted', "Removed charge \"{$charge->description}\" from BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'message' => 'Charge removed'];
    }

    // ── issues and holds ─────────────────────────────────────────────

    #[Permission('clearance.view')]
    public function issues(?int $blId = null): Response
    {
        $bl = $this->bl($blId ?? request()->integer('bl_id'));
        $query = Issue::query()
            ->where('issues.bl_id', $bl->id)
            ->leftJoin('containers', 'containers.id', '=', 'issues.container_id')
            ->leftJoin('users as raisers', 'raisers.id', '=', 'issues.raised_by')
            ->select(['issues.*', 'containers.container_number', 'raisers.name as raised_by_name']);

        if (request()->input('state') === 'open') {
            $query->where('issues.status', 'open');
        }

        return $query->tableResponse(['issues.title', 'issues.details', 'containers.container_number']);
    }

    /** @return array{status: string, issue: Issue} */
    #[Permission('clearance.issues')]
    public function saveIssue(): array
    {
        $issue = request()->integer('id') ? Issue::query()->findOrFail(request()->integer('id')) : new Issue;
        $bl = $this->bl($issue->bl_id ?? request()->integer('bl_id'));
        $data = Validator::validate(request()->all(), [
            'kind' => ['required', Rule::in(array_keys(Issue::KINDS))],
            'title' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:5000'],
            'container_id' => ['nullable', 'integer', Rule::exists('containers', 'id')->where('bl_id', $bl->id)],
            'raised_at' => ['nullable', 'date', 'before_or_equal:now'],
        ], ['container_id.exists' => 'That container is not on this BL.']);

        $new = ! $issue->exists;
        DB::transaction(function () use ($issue, $bl, $data, $new): void {
            $issue->fill([
                ...$data,
                'bl_id' => $bl->id,
                'raised_at' => $data['raised_at'] ?? ($issue->raised_at ?? now()),
                ...($new ? ['raised_by' => auth()->id(), 'status' => 'open'] : []),
            ])->save();
            if ($new) {
                $bl->statusEvents()->create([
                    'field' => 'issue_raised', 'from_value' => $issue->kind, 'to_value' => $issue->title,
                    'occurred_at' => $issue->raised_at, 'recorded_by' => auth()->id(), 'remarks' => $issue->details,
                ]);
            }
        });
        ShRepository::storeLog($new ? 'issue_raised' : 'issue_updated', ($new ? 'Raised' : 'Updated')." \"{$issue->title}\" on BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'issue' => $issue->fresh()];
    }

    /** @return array{status: string, issue: Issue} */
    #[Permission('clearance.issues')]
    public function resolveIssue(?int $id = null): array
    {
        $issue = Issue::query()->findOrFail($id ?? request()->integer('id'));
        $bl = $this->bl($issue->bl_id);
        $data = Validator::validate(request()->all(), [
            'resolution' => ['required', 'string', 'max:2000'],
            'resolved_at' => ['nullable', 'date', 'before_or_equal:now'],
        ], ['resolution.required' => 'Say how it was resolved.']);
        abort_if($issue->status === 'resolved', 422, 'This is already resolved.');

        DB::transaction(function () use ($issue, $bl, $data): void {
            $issue->update([
                'status' => 'resolved', 'resolution' => $data['resolution'],
                'resolved_at' => $data['resolved_at'] ?? now(), 'resolved_by' => auth()->id(),
            ]);
            $bl->statusEvents()->create([
                'field' => 'issue_resolved', 'from_value' => $issue->kind, 'to_value' => $issue->title,
                'occurred_at' => $issue->resolved_at, 'recorded_by' => auth()->id(), 'remarks' => $issue->resolution,
            ]);
        });
        ShRepository::storeLog('issue_resolved', "Resolved \"{$issue->title}\" on BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'issue' => $issue->fresh()];
    }

    /** @return array{status: string, message: string} */
    #[Permission('clearance.issues')]
    public function reopenIssue(?int $id = null): array
    {
        $issue = Issue::query()->findOrFail($id ?? request()->integer('id'));
        $bl = $this->bl($issue->bl_id);
        $issue->update(['status' => 'open', 'resolved_at' => null, 'resolved_by' => null, 'resolution' => null]);
        $bl->statusEvents()->create([
            'field' => 'issue_reopened', 'from_value' => $issue->kind, 'to_value' => $issue->title,
            'occurred_at' => now(), 'recorded_by' => auth()->id(),
        ]);

        return ['status' => 'success', 'message' => 'Reopened'];
    }

    private function bl(?int $id, bool $lock = false): Bl
    {
        return Bl::query()->visibleTo(auth()->user())
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($id ?? request()->integer('bl_id'));
    }
}
