<?php

namespace App\Streams\Ops;

use App\Enums\ContainerStatus;
use App\Enums\ContainerTripPurpose;
use App\Enums\TransportLocationType;
use App\Models\Bl;
use App\Models\Container;
use App\Models\ContainerMovement;
use App\Models\Document;
use App\Models\TransportLocation;
use App\Models\Truck;
use App\Services\ContainerTransport;
use App\Services\DocumentStorage;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Permission('container_transport')]
class ContainerTransportStream extends Stream
{
    #[Permission('container_transport.list')]
    public function dispatch(): Response
    {
        $query = $this->listing()->open();
        if (request()->input('state') === 'assigned') {
            $query->whereNull('container_movements.departed_at');
        }
        if (request()->input('state') === 'in_transit') {
            $query->whereNotNull('container_movements.departed_at');
        }

        return $query->tableResponse(['containers.container_number', 'bls.bl_number', 'destination.name', 'trucks.registration']);
    }

    #[Permission('container_transport.list')]
    public function storage(): Response
    {
        $query = $this->listing()->where('container_movements.purpose', ContainerTripPurpose::YardTransfer->value)
            ->whereNotNull('container_movements.arrived_at')
            ->whereNotExists(fn ($newer) => $newer->selectRaw('1')->from('container_movements as newer')
                ->whereColumn('newer.container_id', 'container_movements.container_id')
                ->whereColumn('newer.id', '>', 'container_movements.id')
                ->where(fn ($travelled) => $travelled->whereNotNull('newer.departed_at')->orWhereNotNull('newer.arrived_at')))
            ->withExists(['container as onward_assigned' => fn (Builder $query) => $query->whereHas('openMovement')]);

        if ($yard = request()->integer('yard_id')) {
            $query->where('destination.id', $yard);
        }

        return $query->tableResponse(['containers.container_number', 'bls.bl_number', 'destination.name']);
    }

    #[Permission('container_transport.list')]
    public function yards(): array
    {
        return [
            'status' => 'success',
            'yards' => TransportLocation::query()->withRoles(TransportLocationType::Yard)
                ->orderBy('name')->get(['id', 'name']),
        ];
    }

    #[Permission('container_transport.list')]
    public function details(?int $id = null): array
    {
        $container = $this->containers()->with(['openMovement', 'latestJourney'])->findOrFail($id ?? request()->integer('container_id'));
        $movements = $container->movements()->visibleTo(auth()->user())
            ->with(['truck:id,registration,transporter', 'origin:id,name', 'destination:id,name'])
            ->latest('id')->get()
            ->map(fn (ContainerMovement $movement) => [
                ...$movement->toArray(),
                'state' => $movement->state(),
                'purpose' => $movement->tripPurpose()?->value,
                'purpose_label' => $movement->tripPurpose()?->label(),
                'eta_local' => $movement->eta_at?->format('Y-m-d\TH:i'),
            ]);

        $blockers = ContainerTransport::assignmentBlockers($container, auth()->user());
        $result = [
            'status' => 'success',
            'bl_id' => $container->bl_id,
            'movements' => $movements,
            'open_id' => $container->openMovement?->id,
            'returning_empty' => $container->status === ContainerStatus::Delivered,
            'empty_returned' => $container->status === ContainerStatus::EmptyReturned,
            'interchange_file' => in_array($container->status, [ContainerStatus::EmptyReturned, ContainerStatus::Closed], true)
                ? $container->interchangeFiles()->latest('id')->first(['id', 'original_name'])
                : null,
            'empty_handover' => in_array($container->status, [ContainerStatus::EmptyReturned, ContainerStatus::Closed], true)
                ? $container->statusEvents()->where('field', 'transport')->where('from_value', 'empty_handover')
                    ->first()?->only(['to_value', 'occurred_at'])
                : null,
            'blocked' => array_values($blockers)[0] ?? null,
            'blockers' => (object) $blockers,
        ];
        if (! auth()->user()->isAllowedTo('container_transport.manage')) {
            return $result;
        }

        $open = $container->openMovement;
        $pickups = ContainerTransport::pickups($container, $open?->origin_id)->orderBy('name')->get(['id', 'name']);
        $cfs = $container->bl->cfs_name;
        $default = $pickups->count() === 1 ? $pickups->first() : $pickups->first(fn ($location) => $cfs && strcasecmp($location->name, $cfs) === 0);

        $purposes = ContainerTransport::purposesFor($container);
        $returnOrigin = $open?->origin_id ?? $container->latestJourney?->destination_id;
        $destinations = ContainerTransport::destinations($container, $open?->destination_id)
            ->when($result['returning_empty'] && $returnOrigin, fn (Builder $query) => $query->whereKeyNot($returnOrigin))
            ->orderBy('name')->get(['id', 'name', 'roles']);
        $delivery = $result['returning_empty'] ? null : $destinations->firstWhere('id', $container->bl->delivery_location_id);
        $trucks = Truck::query()->where('is_active', true)
            ->when($open, fn (Builder $query) => $query->orWhere('id', $open->truck_id))
            ->orderBy('registration')->get(['id', 'registration', 'transporter']);

        return [
            ...$result,
            'pickup_id' => $default?->id,
            'pickup_type' => ContainerTransport::pickupType($container)->label(),
            'pickups' => $pickups,
            'destination_id' => $delivery?->id,
            'purposes' => array_map(fn (ContainerTripPurpose $purpose) => ['value' => $purpose->value, 'label' => $purpose->label()], $purposes),
            'destinations' => $destinations->map(fn (TransportLocation $site) => [
                'id' => $site->id,
                'name' => $site->name,
                'purposes' => array_values(array_map(fn (ContainerTripPurpose $purpose) => $purpose->value,
                    array_filter($purposes, fn (ContainerTripPurpose $purpose) => $site->hasRole($purpose->destinationRole())))),
            ]),
            'trucks' => $trucks,
            'return_truck_id' => $result['returning_empty'] ? $trucks->firstWhere('id', $container->latestJourney?->truck_id)?->id : null,
        ];
    }

    #[Permission('container_transport.manage')]
    public function assign(): array
    {
        $data = $this->assignmentData();
        $timing = Validator::validate(request()->all(), [
            'ready' => ['sometimes', 'boolean'],
            'departed_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);
        $movement = DB::transaction(function () use ($data, $timing): ContainerMovement {
            $container = $this->lockedContainer(request()->integer('container_id'));
            $movement = ContainerTransport::assign($container, $data, auth()->user());
            if ($timing['ready'] ?? false) {
                $departure = isset($timing['departed_at']) ? Carbon::parse($timing['departed_at']) : null;
                // Staff confirm that the container was loaded by the time of departure.
                ContainerTransport::load($container, $movement, $departure ?? now(), auth()->user());
                if ($departure) {
                    ContainerTransport::depart($container, $movement, $departure, auth()->user());
                }
            }

            return $movement;
        });

        return $this->logged($movement, 'assigned', 'Assigned truck');
    }

    #[Permission('container_transport.manage')]
    public function update(): array
    {
        $movement = $this->change(function (Container $container, ContainerMovement $movement): void {
            ContainerTransport::require(in_array($movement->state(), ['assigned', 'in_transit'], true), 'eta_at', 'This movement is complete.');
            if ($movement->loaded_at || $movement->departed_at) {
                $movement->update(Validator::validate(request()->all(), [
                    'eta_at' => ['nullable', 'date'],
                    'dispatch_note' => ['nullable', 'string', 'max:1000'],
                ]));
                $timing = Validator::validate(request()->all(), ['departed_at' => ['nullable', 'date', 'before_or_equal:now']]);
                if (isset($timing['departed_at'])) {
                    ContainerTransport::depart($container, $movement, Carbon::parse($timing['departed_at']), auth()->user());
                }

                return;
            }
            ContainerTransport::saveAssignment($container, $movement, $this->assignmentData());
        });

        return $this->logged($movement, 'updated', 'Updated movement');
    }

    #[Permission('container_transport.manage')]
    public function load(): array
    {
        $time = $this->milestoneTime();
        $movement = $this->change(fn (Container $container, ContainerMovement $movement) => ContainerTransport::load($container, $movement, $time, auth()->user()));

        return $this->logged($movement, 'loaded', 'Recorded loading');
    }

    #[Permission('container_transport.manage')]
    public function depart(): array
    {
        $time = $this->milestoneTime();
        $movement = $this->change(fn (Container $container, ContainerMovement $movement) => ContainerTransport::depart($container, $movement, $time, auth()->user()));

        return $this->logged($movement, 'departed', 'Recorded departure');
    }

    #[Permission('container_transport.manage')]
    public function arrive(): array
    {
        $time = $this->milestoneTime();
        $file = $this->interchangeFile();
        $data = Validator::validate(request()->all(), ['confirm' => ['sometimes', 'boolean']]);
        $confirm = (bool) ($data['confirm'] ?? false);
        $movement = $this->withInterchange($file, fn () => $this->change(
            fn (Container $container, ContainerMovement $movement) => ContainerTransport::arrive($container, $movement, $time, auth()->user(), $confirm),
        ));

        return $this->logged($movement, 'arrived', 'Recorded arrival');
    }

    #[Permission('container_transport.manage')]
    public function uploadInterchange(): array
    {
        $file = $this->interchangeFile(required: true);
        $data = Validator::validate(request()->all(), ['container_id' => ['required', 'integer']]);
        $this->withInterchange($file, fn () => $this->lockedContainer($data['container_id']));

        return ['status' => 'success', 'message' => 'Interchange file uploaded'];
    }

    #[Permission('container_transport.manage')]
    public function cancel(): array
    {
        $movement = $this->change(function (Container $container, ContainerMovement $movement): void {
            ContainerTransport::require($movement->state() === 'assigned' && ! $movement->loaded_at, 'id', 'Only an assignment awaiting loading can be cancelled.');
            $movement->update(['cancelled_at' => now()]);
        });

        return $this->logged($movement, 'cancelled', 'Cancelled assignment');
    }

    private function listing(): Builder
    {
        return ContainerMovement::query()->visibleTo(auth()->user())
            ->join('containers', 'containers.id', '=', 'container_movements.container_id')
            ->join('bls', 'bls.id', '=', 'containers.bl_id')
            ->join('transport_locations as origin', 'origin.id', '=', 'container_movements.origin_id')
            ->join('transport_locations as destination', 'destination.id', '=', 'container_movements.destination_id')
            ->join('trucks', 'trucks.id', '=', 'container_movements.truck_id')
            ->select(['container_movements.*', 'containers.container_number', 'containers.bl_id', 'bls.bl_number',
                'origin.name as origin_name', 'destination.name as destination_name', 'trucks.registration']);
    }

    private function containers(): Builder
    {
        return Container::query()->visibleTo(auth()->user())->with('bl:id,client_id,clearance_route,cfs_name,pickup_location_id,delivery_location_id');
    }

    private function lockedContainer(int $id): Container
    {
        $user = auth()->user();
        $blId = Container::query()->visibleTo($user)->findOrFail($id, ['id', 'bl_id'])->bl_id;
        $bl = Bl::query()->visibleTo($user)->lockForUpdate()->findOrFail($blId);
        $container = Container::query()->visibleTo($user)->lockForUpdate()->findOrFail($id);
        $container->setRelation('bl', $bl);

        return $container->load(['openMovement', 'latestJourney']);
    }

    private function change(callable $change): ContainerMovement
    {
        $id = request()->integer('id');
        $containerId = ContainerMovement::query()->visibleTo(auth()->user())->findOrFail($id)->container_id;

        return DB::transaction(function () use ($containerId, $id, $change): ContainerMovement {
            $container = $this->lockedContainer($containerId);
            $movement = $container->movements()->visibleTo(auth()->user())->findOrFail($id);
            $change($container, $movement);

            return $movement;
        });
    }

    private function assignmentData(): array
    {
        return Validator::validate(request()->all(), [
            'truck_id' => ['required', 'integer'],
            'origin_id' => ['required', 'integer'],
            'destination_id' => ['required', 'integer', 'different:origin_id'],
            'purpose' => ['nullable', Rule::enum(ContainerTripPurpose::class)],
            'driver' => ['nullable', 'string', 'max:255'],
            'eta_at' => ['nullable', 'date'],
            'dispatch_note' => ['nullable', 'string', 'max:1000'],
        ], ['destination_id.different' => 'Choose a destination different from the pickup site.']);
    }

    private function milestoneTime(): Carbon
    {
        $data = Validator::validate(request()->all(), [
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        return Carbon::parse($data['occurred_at'] ?? now());
    }

    private function interchangeFile(bool $required = false): ?UploadedFile
    {
        $data = Validator::validate(request()->all(), [
            'file' => [$required ? 'required' : 'nullable', 'file', 'mimes:'.DocumentStorage::MIMES, 'max:'.DocumentStorage::MAX_KB],
        ]);
        $file = $data['file'] ?? null;
        abort_if($file && ! auth()->user()->isAllowedTo('documents.upload'), 403);

        return $file;
    }

    private function withInterchange(?UploadedFile $file, callable $record): Container|ContainerMovement
    {
        if (! $file) {
            return $record();
        }

        $document = null;
        try {
            return DB::transaction(function () use ($file, $record, &$document) {
                $result = $record();
                $container = $result instanceof ContainerMovement ? $result->container : $result;
                ContainerTransport::require($container->status === ContainerStatus::EmptyReturned, 'file', 'Confirm empty return before uploading the interchange file.');
                if (! $container->interchangeFiles()->exists()) {
                    $document = DocumentStorage::store($container->bl, $file, null, Document::CONTAINER_INTERCHANGE, ['container_id' => $container->id], null);
                }

                return $result;
            });
        } catch (\Throwable $error) {
            if ($document) {
                Storage::disk($document->disk)->deleteDirectory(dirname($document->path));
            }

            throw $error;
        }
    }

    private function logged(ContainerMovement $movement, string $event, string $message): array
    {
        ShRepository::storeLog("transport_{$event}", "{$message} for {$movement->container->container_number}", $movement->container);

        return ['status' => 'success', 'id' => $movement->id, 'message' => $message];
    }
}
