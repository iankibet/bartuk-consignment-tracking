<?php

namespace App\Streams\Admin;

use App\Models\Voyage;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Vessel calls. Setting ETA/ATA here updates every BL on the voyage.
 */
#[Permission('voyages')]
class VoyagesStream extends Stream
{
    #[Permission('voyages.list')]
    public function list(): Response
    {
        return Voyage::query()
            ->leftJoin('shipping_lines', 'shipping_lines.id', '=', 'voyages.shipping_line_id')
            ->select([
                'voyages.id', 'voyages.shipping_line_id', 'voyages.vessel_name', 'voyages.voyage_number',
                'voyages.port_of_loading', 'voyages.eta', 'voyages.ata', 'voyages.created_at',
                'shipping_lines.name as shipping_line',
            ])
            ->withCount('bls')
            ->tableResponse(['voyages.vessel_name', 'voyages.voyage_number', 'shipping_lines.name', 'voyages.port_of_loading']);
    }

    /** @return array{status: string, voyage: Voyage} */
    #[Permission('voyages.create')]
    public function create(): array
    {
        return $this->persist(new Voyage);
    }

    /** @return array{status: string, voyage: Voyage} */
    #[Permission('voyages.update')]
    public function update(?int $id = null): array
    {
        return $this->persist(Voyage::query()->findOrFail($id ?? request()->integer('id')));
    }

    /** @return array{status: string, voyage: Voyage} */
    private function persist(Voyage $voyage): array
    {
        $data = Validator::validate(request()->all(), [
            'shipping_line_id' => ['nullable', 'integer', Rule::exists('shipping_lines', 'id')],
            'vessel_name' => ['required', 'string', 'max:255'],
            'voyage_number' => [
                'required', 'string', 'max:50',
                Rule::unique('voyages', 'voyage_number')
                    ->where('vessel_name', request()->input('vessel_name'))
                    ->ignore($voyage->id),
            ],
            'port_of_loading' => ['nullable', 'string', 'max:255'],
            'eta' => ['nullable', 'date'],
            'ata' => ['nullable', 'date'],
        ], ['voyage_number.unique' => 'This vessel already has a voyage with that number.']);

        $voyage->fill($data)->save();
        $created = $voyage->wasRecentlyCreated;
        ShRepository::storeLog($created ? 'voyage_created' : 'voyage_updated', ($created ? 'Created' : 'Updated')." voyage {$voyage->label()}", $voyage);

        return ['status' => 'success', 'voyage' => $voyage->fresh()];
    }
}
