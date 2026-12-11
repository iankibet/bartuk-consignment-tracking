<?php

namespace App\Streams\Ops;

use App\Enums\BlStatus;
use App\Enums\ClearanceRoute;
use App\Enums\TransportLocationType;
use App\Models\Bl;
use App\Models\BlCategory;
use App\Models\Client;
use App\Models\Container;
use App\Models\ShippingLine;
use App\Models\StatusEvent;
use App\Models\TransportLocation;
use App\Models\Voyage;
use App\Services\ChargeClock;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bills of lading. Staff and admins manage them; client logins can list and
 * open their own client's BLs only (every query goes through visibleTo()).
 */
#[Permission('bls')]
class BlsStream extends Stream
{
    #[Permission('bls.list')]
    public function list(): Response
    {
        $query = $this->visible()
            ->leftJoin('clients', 'clients.id', '=', 'bls.client_id')
            ->leftJoin('voyages', 'voyages.id', '=', 'bls.voyage_id')
            ->select([
                'bls.id', 'bls.bl_number', 'bls.client_id', 'bls.clearance_route', 'bls.status',
                'bls.eta_override', 'bls.voyage_id', 'bls.allocated_at', 'bls.created_at',
                'clients.name as client', 'voyages.vessel_name', 'voyages.voyage_number',
            ])
            ->with('voyage:id,eta,ata')
            ->withCount('containers');

        if ($status = request()->input('status')) {
            $status === 'open'
                ? $query->where('bls.status', '!=', BlStatus::Closed->value)
                : $query->where('bls.status', $status);
        }
        if ($clientId = request()->integer('client_id')) {
            $query->where('bls.client_id', $clientId);
        }

        return $query->tableResponse(['bls.bl_number', 'clients.name', 'voyages.vessel_name', 'voyages.voyage_number', 'bls.consignee']);
    }

    /** @return array{status: string, bl: Bl, statuses: array<int, array{value: string, label: string}>} */
    #[Permission('bls.view')]
    public function get(?int $id = null): array
    {
        $bl = $this->visible()
            ->with(['client:id,name', 'deliveryLocation:id,name', 'pickupLocation:id,name', 'category:id,name', 'shippingLine:id,name', 'voyage', 'statusEvents.recorder:id,name'])
            ->when(Gate::allows('containers.list'), fn (Builder $query) => $query->withCount('containers'))
            ->when(Gate::allows('clearance.view'), fn (Builder $query) => $query->withCount([
                'issues as open_holds_count' => fn (Builder $issues) => $issues->where('status', 'open')->where('kind', 'hold'),
            ]))
            ->when(Gate::allows('documents.view'), fn (Builder $query) => $query->withCount([
                'documentRequests as open_document_requests_count' => fn (Builder $requests) => $requests->where('status', 'open'),
            ]))
            ->findOrFail($id ?? request()->integer('id'));

        return ['status' => 'success', 'bl' => $bl, 'statuses' => BlStatus::options()];
    }

    /**
     * Choices for the BL form.
     *
     * @return array<string, mixed>
     */
    #[Permission('bls.create')]
    public function formOptions(): array
    {
        return $this->formChoices();
    }

    /** @return array<string, mixed> */
    #[Permission('bls.update')]
    public function editOptions(): array
    {
        return $this->formChoices();
    }

    /** @return array<string, mixed> */
    private function formChoices(): array
    {
        return [
            'status' => 'success',
            'clients' => Client::query()->visibleTo(auth()->user())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => BlCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'shipping_lines' => ShippingLine::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'default_free_days']),
            'voyages' => Voyage::query()->with('shippingLine:id,name,default_free_days')->latest('eta')->limit(200)
                ->get(['id', 'shipping_line_id', 'vessel_name', 'voyage_number', 'eta'])
                ->map(fn (Voyage $v) => [
                    'id' => $v->id,
                    'name' => $v->label().($v->eta ? ' · ETA '.$v->eta->format('j M Y') : ''),
                    'shipping_line' => $v->shippingLine,
                ]),
            'delivery_locations' => TransportLocation::query()
                ->withRoles(TransportLocationType::ClientSite)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name']),
            'routes' => ClearanceRoute::options(),
            'statuses' => BlStatus::options(),
        ];
    }

    /** @return array{status: string, bl: Bl} */
    #[Permission('bls.create')]
    public function create(): array
    {
        $bl = new Bl(['created_by' => auth()->id()]);
        DB::transaction(fn () => $bl->fill($this->validated($bl))->save());
        $bl->statusEvents()->create([
            'field' => 'status', 'from_value' => null, 'to_value' => $bl->status->value,
            'occurred_at' => now(), 'recorded_by' => auth()->id(), 'remarks' => 'BL added',
        ]);
        ShRepository::storeLog('bl_created', "Added BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'bl' => $bl->fresh()];
    }

    /** @return array{status: string, bl: Bl} */
    #[Permission('bls.update')]
    public function update(?int $id = null): array
    {
        $bl = DB::transaction(function () use ($id): Bl {
            $bl = $this->visible()->lockForUpdate()->findOrFail($id ?? request()->integer('id'));
            $bl->fill($this->validated($bl));
            if ($bl->isDirty('client_id') && $bl->containers()->visibleTo(auth()->user())->whereHas('movements')->exists()) {
                throw ValidationException::withMessages(['client_id' => 'The client cannot be changed after transport has been recorded.']);
            }
            $bl->save();

            // The BL's free days and route feed its containers' charge start dates.
            if ($bl->wasChanged(['remarshalling_free_days', 'storage_free_days', 'clearance_route'])) {
                $clock = ChargeClock::current();
                foreach ($bl->containers()->get() as $container) {
                    $container->setRelation('bl', $bl);
                    $clock->apply($container);
                    $container->saveQuietly();
                }
            }
            ShRepository::storeLog('bl_updated', "Updated BL {$bl->bl_number}", $bl);

            return $bl;
        }, attempts: 3);

        return ['status' => 'success', 'bl' => $bl->fresh()];
    }

    /** @return array{status: string, bl: Bl} */
    #[Permission('bls.change_status')]
    public function changeStatus(?int $id = null): array
    {
        $bl = $this->visible()->findOrFail($id ?? request()->integer('id'));
        $data = Validator::validate(request()->all(), [
            'status' => ['required', Rule::enum(BlStatus::class)],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], ['occurred_at.before_or_equal' => 'This can\'t be in the future.']);

        $to = BlStatus::from($data['status']);
        abort_if($to === $bl->status, 422, "The BL is already {$to->label()}.");

        $bl->changeStatus($to, Carbon::parse($data['occurred_at'] ?? now()), auth()->user(), $data['remarks'] ?? null);
        ShRepository::storeLog('bl_status_changed', "BL {$bl->bl_number} moved to {$to->label()}", $bl);

        return ['status' => 'success', 'bl' => $bl->fresh()];
    }

    /** @return array{status: string, message: string} */
    #[Permission('bls.delete')]
    public function destroy(?int $id = null): array
    {
        $bl = $this->visible()->findOrFail($id ?? request()->integer('id'));
        // containers go with the BL (FK cascade); their history has no FK, so clear it here
        StatusEvent::query()->where('subject_type', (new Container)->getMorphClass())
            ->whereIn('subject_id', $bl->containers()->select('id'))->delete();
        $bl->documents()->get()->each->delete(); // deletes the files as well
        $bl->statusEvents()->delete();
        $bl->delete();
        ShRepository::storeLog('bl_deleted', "Deleted BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'message' => 'BL deleted'];
    }

    /** @return Builder<Bl> */
    private function visible(): Builder
    {
        return Bl::query()->visibleTo(auth()->user());
    }

    /** @return array<string, mixed> */
    private function validated(Bl $bl): array
    {
        $required = $bl->exists ? ['sometimes', 'required'] : ['required'];
        $route = request()->input('clearance_route', $bl->clearance_route?->value);
        $routingSubmitted = request()->hasAny(['clearance_route', 'cfs_name']);
        $needsCfsName = $routingSubmitted && $route === ClearanceRoute::Cfs->value
            && (request()->has('cfs_name') || $bl->clearance_route !== ClearanceRoute::Cfs || blank($bl->cfs_name));

        $data = Validator::validate(request()->all(), [
            'bl_number' => [...$required, 'string', 'max:50', Rule::unique('bls', 'bl_number')->ignore($bl->id)],
            'client_id' => [...$required, 'integer', Rule::exists('clients', 'id')],
            'bl_category_id' => [$bl->exists ? 'nullable' : 'required', 'integer', Rule::exists('bl_categories', 'id')],
            'shipping_line_id' => ['nullable', 'integer', Rule::exists('shipping_lines', 'id')],
            'voyage_id' => ['nullable', 'integer', Rule::exists('voyages', 'id')],
            'mode' => [...$required, Rule::in(['sea', 'air'])],
            'delivery_location_id' => [Rule::requiredIf(! $bl->exists && ! request()->filled('clearance_route')), 'nullable', 'integer'],
            'clearance_route' => ['sometimes', 'required', Rule::enum(ClearanceRoute::class)],
            'cfs_name' => [Rule::requiredIf($needsCfsName), 'nullable', 'string', 'max:255'],
            'consignee' => ['nullable', 'string', 'max:255'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'goods_description' => ['nullable', 'string', 'max:2000'],
            'hs_code' => ['nullable', 'string', 'max:20'],
            'idf_number' => ['nullable', 'string', 'max:50'],
            'entry_number' => ['nullable', 'string', 'max:50'],
            'entry_lodged_at' => ['nullable', 'date'],
            'delivery_order_received_at' => ['nullable', 'date'],
            'eta_override' => ['nullable', 'date'],
            'remarshalling_free_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'storage_free_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'allocated_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'bl_category_id.required' => 'Select a BL category.',
            'delivery_location_id.required' => 'Select a delivery destination.',
            'cfs_name.required' => 'Name the CFS the cargo is going to.',
        ]);

        if (isset($data['delivery_location_id'])) {
            $site = TransportLocation::query()
                ->withRoles(TransportLocationType::ClientSite)
                ->where('is_active', true)->lockForUpdate()->find($data['delivery_location_id']);
            if (! $site) {
                throw ValidationException::withMessages(['delivery_location_id' => 'Select an active delivery site.']);
            }
        }

        if (! $bl->exists) {
            $data['clearance_route'] ??= null;
        }
        if ($routingSubmitted && $bl->pickup_location_id) {
            if ($route !== $bl->clearance_route?->value || (array_key_exists('cfs_name', $data) && $data['cfs_name'] !== $bl->cfs_name)) {
                throw ValidationException::withMessages(['clearance_route' => 'Change the pickup point in Clearance to update the route.']);
            }
            unset($data['clearance_route'], $data['cfs_name']);

            return $data;
        }

        if ($routingSubmitted && $route !== ClearanceRoute::Cfs->value) {
            $data['cfs_name'] = null;
        }

        return $data;
    }
}
