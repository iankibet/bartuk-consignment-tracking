<?php

namespace App\Streams\Admin;

use App\Models\Truck;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Permission('trucks')]
class TrucksStream extends Stream
{
    #[Permission('trucks.list')]
    public function list(): Response
    {
        return Truck::query()->tableResponse(['registration', 'transporter']);
    }

    #[Permission('trucks.manage')]
    public function save(): array
    {
        $truck = request()->filled('id') ? Truck::query()->findOrFail(request()->integer('id')) : new Truck;
        $input = request()->all();
        if (is_string($input['registration'] ?? null)) {
            $input['registration'] = strtoupper(preg_replace('/[\s-]+/', '', $input['registration']));
        }

        $truck->fill(Validator::validate($input, [
            'registration' => ['required', 'alpha_num:ascii', 'max:30', Rule::unique('trucks')->ignore($truck->id)],
            'transporter' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]))->save();

        ShRepository::storeLog('truck_saved', "Saved truck {$truck->registration}", $truck);

        return ['status' => 'success', 'truck' => $truck];
    }
}
