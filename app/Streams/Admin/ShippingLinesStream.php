<?php

namespace App\Streams\Admin;

use App\Models\ShippingLine;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Permission('shipping_lines')]
class ShippingLinesStream extends Stream
{
    #[Permission('shipping_lines.list')]
    public function list(): Response
    {
        return ShippingLine::query()
            ->select(['id', 'name', 'code', 'default_free_days', 'is_active', 'created_at'])
            ->withCount('bls')
            ->tableResponse(['name', 'code']);
    }

    /** @return array{status: string, shipping_line: ShippingLine} */
    #[Permission('shipping_lines.create')]
    public function create(): array
    {
        return $this->persist(new ShippingLine);
    }

    /** @return array{status: string, shipping_line: ShippingLine} */
    #[Permission('shipping_lines.update')]
    public function update(?int $id = null): array
    {
        return $this->persist(ShippingLine::query()->findOrFail($id ?? request()->integer('id')));
    }

    /** @return array{status: string, shipping_line: ShippingLine} */
    private function persist(ShippingLine $line): array
    {
        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('shipping_lines', 'name')->ignore($line->id)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('shipping_lines', 'code')->ignore($line->id)],
            'default_free_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['boolean'],
        ]);

        $line->fill($data)->save();
        $created = $line->wasRecentlyCreated;
        ShRepository::storeLog($created ? 'shipping_line_created' : 'shipping_line_updated', ($created ? 'Created' : 'Updated')." shipping line {$line->name}", $line);

        return ['status' => 'success', 'shipping_line' => $line->fresh()];
    }
}
