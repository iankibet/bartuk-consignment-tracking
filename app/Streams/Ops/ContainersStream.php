<?php

namespace App\Streams\Ops;

use App\Enums\ClearanceRoute;
use App\Enums\ContainerStatus;
use App\Models\Bl;
use App\Models\Container;
use App\Services\ContainerOverview;
use App\Services\ContainerTransport;
use App\Support\ContainerNumber;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Containers under a BL. Staff and admins manage them (one at a time or in
 * bulk); client logins see their own BLs' containers read-only.
 */
#[Permission('containers')]
class ContainersStream extends Stream
{
    /** Sizes offered in forms; others are accepted as typed. */
    public const SIZES = ['40FT', '20FT', 'Special', '20GP', '40GP', '40HC', '20RF', '40RF', '20OT', '40OT', '20FR', '40FR'];

    #[Permission('containers.list')]
    public function list(?int $blId = null): Response
    {
        $blId ??= request()->integer('bl_id');

        return $this->visible()
            ->where('containers.bl_id', $blId)
            ->with(['bl:id,clearance_route', ...Container::TRANSPORT_RELATIONS])
            ->select(['containers.*'])
            ->tableResponse(['containers.container_number', 'containers.seal_number', 'containers.size_type']);
    }

    #[Permission('containers.list')]
    public function overview(): Response
    {
        return ContainerOverview::rows(
            auth()->user(),
            request()->string('tracking_status')->toString(),
            request()->string('current_location')->toString(),
        )->tableResponse([
            'containers.container_number', 'containers.seal_number', 'bls.bl_number', 'clients.name',
            'bls.cfs_name', 'arrived_site.name', 'pickup_site.name',
        ]);
    }

    #[Permission('containers.list')]
    public function overviewFilters(): array
    {
        return [
            'status' => 'success',
            'statuses' => ContainerOverview::statuses(),
            'locations' => ContainerOverview::locationOptions(auth()->user()),
        ];
    }

    /** @return array{status: string, container: Container, status_labels: array<string, string>, available_statuses: array} */
    #[Permission('containers.list')]
    public function get(?int $id = null): array
    {
        $container = $this->visible()
            ->with(['bl:id,bl_number,client_id,clearance_route,cfs_name', 'bl.client:id,name', 'statusEvents.recorder:id,name', ...Container::TRANSPORT_RELATIONS])
            ->findOrFail($id ?? request()->integer('id'));

        $available = auth()->user()->isAllowedTo('containers.change_status')
            ? array_values(array_filter(
                ContainerStatus::optionsForRoute($container->clearanceRoute()),
                fn (array $option) => $option['value'] !== $container->status->value
                    && ContainerTransport::allowsManualStatus($container, ContainerStatus::from($option['value'])),
            ))
            : [];

        return [
            'status' => 'success',
            'container' => $container,
            'status_labels' => array_column(ContainerStatus::options(), 'label', 'value'),
            'available_statuses' => $available,
        ];
    }

    /**
     * Statuses and sizes for a BL's forms (the steps depend on its route).
     *
     * @return array<string, mixed>
     */
    #[Permission('containers.list')]
    public function options(?int $blId = null): array
    {
        $bl = Bl::query()->visibleTo(auth()->user())->findOrFail($blId ?? request()->integer('bl_id'));

        return [
            'status' => 'success',
            'statuses' => array_values(array_filter(ContainerStatus::optionsForRoute($bl->clearance_route),
                fn (array $option) => ! in_array($option['value'], [ContainerStatus::Loaded->value, ContainerStatus::EmptyReturned->value], true))),
            'all_statuses' => ContainerStatus::options(),
            'sizes' => self::SIZES,
        ];
    }

    /**
     * Add many containers to a BL from pasted lines: "NUMBER [SIZE] [SEAL]",
     * one per line (spaces, commas or tabs between). All or nothing: any bad
     * line rejects the batch with every problem listed.
     *
     * @return array{status: string, added: int, message: string}
     */
    #[Permission('containers.create')]
    public function bulkAdd(): array
    {
        $data = Validator::validate(request()->all(), [
            'bl_id' => ['required', 'integer'],
            'containers' => ['required', 'string', 'max:20000'],
            'size_type' => ['nullable', 'string', 'max:10'],
        ], ['containers.required' => 'Paste at least one container number.']);

        $bl = Bl::query()->visibleTo(auth()->user())->findOrFail($data['bl_id']);
        $existing = $bl->containers()->pluck('container_number')->all();

        $rows = [];
        $problems = [];
        foreach (preg_split('/\R/', $data['containers']) as $i => $line) {
            $parts = preg_split('/[\s,;]+/', trim($line), -1, PREG_SPLIT_NO_EMPTY);
            if (! $parts) {
                continue;
            }
            $number = ContainerNumber::normalize($parts[0]);
            $lineNo = $i + 1;

            if (! ContainerNumber::isWellFormed($number)) {
                $problems[] = "Line {$lineNo}: {$parts[0]} is not a container number (4 letters + 7 digits).";
            } elseif (in_array($number, $existing, true) || isset($rows[$number])) {
                $problems[] = "Line {$lineNo}: {$number} is already on this BL.";
            } else {
                $size = isset($parts[1]) ? strtoupper($parts[1]) : ($data['size_type'] ?? null);
                $rows[$number] = [
                    'container_number' => $number,
                    'size_type' => $size === 'SPECIAL' ? 'Special' : $size,
                    'seal_number' => $parts[2] ?? null,
                ];
            }
        }

        if ($problems) {
            throw ValidationException::withMessages(['containers' => $problems]);
        }
        if (! $rows) {
            throw ValidationException::withMessages(['containers' => ['Paste at least one container number.']]);
        }

        DB::transaction(function () use ($bl, $rows): void {
            foreach ($rows as $row) {
                $container = $bl->containers()->create($row);
                $container->statusEvents()->create([
                    'field' => 'status', 'to_value' => $container->status->value,
                    'occurred_at' => now(), 'recorded_by' => auth()->id(), 'remarks' => 'Container added',
                ]);
            }
        });

        $count = count($rows);
        ShRepository::storeLog('containers_added', "Added {$count} container(s) to BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'added' => $count, 'message' => "{$count} container(s) added"];
    }

    /** @return array{status: string, container: Container} */
    #[Permission('containers.update')]
    public function update(?int $id = null): array
    {
        $container = $this->visible()->with('bl')->findOrFail($id ?? request()->integer('id'));
        $data = Validator::validate(request()->all(), [
            'container_number' => ['required', 'string', 'max:20'],
            'size_type' => ['nullable', 'string', 'max:10'],
            'seal_number' => ['nullable', 'string', 'max:50'],
            'gross_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'clearance_route' => ['nullable', Rule::enum(ClearanceRoute::class)],
            'remarshalling_free_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'storage_free_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:5000'],
            ...array_fill_keys(Container::TRACKED_DATES, ['nullable', 'date']),
        ]);

        $data['container_number'] = ContainerNumber::normalize($data['container_number']);
        $this->assertNumber($data['container_number'], $container);

        $container->fill($data);
        if ($container->isDirty('empty_returned_at') && $container->empty_returned_at
            && ! in_array($container->status, [ContainerStatus::EmptyReturned, ContainerStatus::Closed], true)) {
            throw ValidationException::withMessages(['empty_returned_at' => 'Confirm the empty return in Transport to set the return date.']);
        }
        $changedDates = array_intersect(array_keys($container->getDirty()), Container::TRACKED_DATES);
        $before = $container->getOriginal();

        DB::transaction(function () use ($container, $changedDates, $before): void {
            $container->save();
            // corrected dates are part of the history too
            foreach ($changedDates as $column) {
                $container->statusEvents()->create([
                    'field' => $column,
                    'from_value' => $before[$column]?->format('Y-m-d'),
                    'to_value' => $container->{$column}?->format('Y-m-d'),
                    'occurred_at' => now(),
                    'recorded_by' => auth()->id(),
                ]);
            }
        });
        ShRepository::storeLog('container_updated', "Updated container {$container->container_number}", $container);

        return ['status' => 'success', 'container' => $container->fresh()];
    }

    /**
     * Move one or many containers to a status. The status's date column is
     * set from occurred_at (for every container in the batch).
     *
     * @return array{status: string, updated: int, message: string}
     */
    #[Permission('containers.change_status')]
    public function changeStatus(): array
    {
        $data = Validator::validate(request()->all(), [
            'ids' => ['required_without:id', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'id' => ['nullable', 'integer'],
            'status' => ['required', Rule::enum(ContainerStatus::class)],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], ['occurred_at.before_or_equal' => 'This can\'t be in the future.']);

        $ids = $data['ids'] ?? [$data['id']];
        $containers = $this->visible()->with('bl')->whereIn('containers.id', $ids)->get();
        abort_if($containers->count() !== count(array_unique($ids)), 404, 'Some containers were not found.');

        $to = ContainerStatus::from($data['status']);
        $wrongRoute = $containers->reject(fn (Container $c) => in_array($to, ContainerStatus::stepsFor($c->clearanceRoute()), true));
        if ($wrongRoute->isNotEmpty()) {
            throw ValidationException::withMessages(['status' => [
                "{$to->label()} doesn't apply to the route of: ".$wrongRoute->pluck('container_number')->implode(', ').'.',
            ]]);
        }

        $occurredAt = Carbon::parse($data['occurred_at'] ?? now());
        DB::transaction(function () use ($containers, $to, $occurredAt, $data): void {
            $containers = $this->visible()->with(['bl', 'openMovement', 'latestJourney'])
                ->whereKey($containers->modelKeys())->orderBy('id')->lockForUpdate()->get();

            foreach ($containers as $container) {
                if ($container->status === $to) {
                    continue;
                }
                if (! ContainerTransport::allowsManualStatus($container, $to)) {
                    $message = match ($to) {
                        ContainerStatus::Loaded => 'Open Transport and assign a truck to record loading.',
                        ContainerStatus::EmptyReturned => 'Open Transport to assign a return truck and confirm the empty return.',
                        ContainerStatus::Closed => "Confirm empty return and upload the interchange file for {$container->container_number} before closing.",
                        default => "Use Transport to update {$container->container_number}'s journey.",
                    };
                    throw ValidationException::withMessages(['status' => $message]);
                }
                $container->changeStatus($to, $occurredAt, auth()->user(), $data['remarks'] ?? null);
            }
        });

        $count = $containers->count();
        ShRepository::storeLog('containers_status_changed', "Moved {$count} container(s) to {$to->label()}", $containers->first()->bl);

        return ['status' => 'success', 'updated' => $count, 'message' => "{$count} container(s) updated"];
    }

    /** @return array{status: string, message: string} */
    #[Permission('containers.delete')]
    public function destroy(?int $id = null): array
    {
        $container = $this->visible()->findOrFail($id ?? request()->integer('id'));
        $container->statusEvents()->delete();
        $container->delete();
        ShRepository::storeLog('container_deleted', "Removed container {$container->container_number}", $container);

        return ['status' => 'success', 'message' => 'Container removed'];
    }

    /** @return Builder<Container> */
    private function visible(): Builder
    {
        return Container::query()->visibleTo(auth()->user());
    }

    private function assertNumber(string $number, Container $container): void
    {
        $error = match (true) {
            ! ContainerNumber::isWellFormed($number) => 'Not a container number (4 letters + 7 digits).',
            Container::query()->where('bl_id', $container->bl_id)->where('container_number', $number)->whereKeyNot($container->id)->exists() => 'Already on this BL.',
            default => null,
        };

        if ($error) {
            throw ValidationException::withMessages(['container_number' => [$error]]);
        }
    }
}
