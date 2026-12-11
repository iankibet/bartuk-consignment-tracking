<?php

namespace App\Streams\Admin;

use App\Enums\ContainerTripPurpose;
use App\Enums\TransportLocationType;
use App\Models\Bl;
use App\Models\ContainerMovement;
use App\Models\TransportLocation;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Permission('transport_locations')]
class TransportLocationsStream extends Stream
{
    #[Permission('transport_locations.list')]
    public function list(): Response
    {
        return TransportLocation::query()
            ->tableResponse(['name', 'address']);
    }

    #[Permission('transport_locations.list')]
    public function options(): array
    {
        return [
            'status' => 'success',
            'types' => array_map(fn (TransportLocationType $type) => ['value' => $type->value, 'label' => $type->label()], TransportLocationType::cases()),
        ];
    }

    #[Permission('transport_locations.manage')]
    public function save(): array
    {
        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:255'],
            'roles' => ['required_without:type', 'array', 'list', 'min:1', 'max:6'],
            'roles.*' => ['required', 'distinct', Rule::enum(TransportLocationType::class)],
            'type' => ['required_without:roles', Rule::enum(TransportLocationType::class)],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);

        $location = DB::transaction(function () use ($data): TransportLocation {
            $location = request()->filled('id')
                ? TransportLocation::query()->lockForUpdate()->findOrFail(request()->integer('id'))
                : new TransportLocation;
            $roles = $data['roles'] ?? [$data['type']];
            foreach (array_diff($location->roles ?? [], $roles) as $removed) {
                if ($this->roleInUse($location, TransportLocationType::from($removed))) {
                    $field = isset($data['roles']) ? 'roles' : 'type';
                    throw ValidationException::withMessages([$field => 'Keep roles used by a BL or an open movement.']);
                }
            }
            unset($data['type']);
            $location->fill([...$data, 'roles' => $roles])->save();

            return $location;
        });

        ShRepository::storeLog('transport_location_saved', "Saved transport location {$location->name}", $location);

        return ['status' => 'success', 'location' => $location];
    }

    private function roleInUse(TransportLocation $location, TransportLocationType $role): bool
    {
        $user = auth()->user();
        $bls = Bl::query()->visibleTo($user);
        $movements = ContainerMovement::query()->visibleTo($user)->open();
        if ($route = $role->clearanceRoute()) {
            return $bls->where('pickup_location_id', $location->id)->where('clearance_route', $route->value)->exists()
                || $movements->where('origin_id', $location->id)->exists();
        }

        $purpose = match ($role) {
            TransportLocationType::Yard => ContainerTripPurpose::YardTransfer,
            TransportLocationType::ClientSite => ContainerTripPurpose::Delivery,
            TransportLocationType::ReturnDepot => ContainerTripPurpose::EmptyReturn,
        };

        return ($role === TransportLocationType::ClientSite && $bls->where('delivery_location_id', $location->id)->exists())
            || $movements->where('destination_id', $location->id)->where('purpose', $purpose->value)->exists();
    }
}
