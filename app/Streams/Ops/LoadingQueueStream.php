<?php

namespace App\Streams\Ops;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Services\LoadingQueue;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The FIFO loading queue (per BL) and the containers still waiting for
 * clearance. Marking ready / loaded goes through here so FIFO is checked.
 */
#[Permission('loading_queue')]
class LoadingQueueStream extends Stream
{
    #[Permission('loading_queue.list')]
    public function queue(): Response
    {
        return $this->listing(LoadingQueue::loadable(auth()->user()), byBl: true);
    }

    #[Permission('loading_queue.list')]
    public function waiting(): Response
    {
        return $this->listing(LoadingQueue::waiting(auth()->user()), byBl: false);
    }

    /**
     * Counts for the page header.
     *
     * @return array{status: string, ready: int, loadable: int, waiting: int}
     */
    #[Permission('loading_queue.list')]
    public function counts(): array
    {
        $user = auth()->user();

        return [
            'status' => 'success',
            'loadable' => LoadingQueue::loadable($user)->count(),
            'ready' => LoadingQueue::loadable($user)->where('containers.status', ContainerStatus::ReadyToLoad->value)->count(),
            'waiting' => LoadingQueue::waiting($user)->count(),
        ];
    }

    /**
     * Mark containers ready for loading or loaded. Only containers in the
     * queue qualify; loading ahead of an earlier container of the same BL
     * needs confirm_skip (the UI asks first).
     *
     * @return array{status: string, updated: int, message: string}
     */
    #[Permission('loading_queue.update')]
    public function mark(): array
    {
        $data = Validator::validate(request()->all(), [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in([ContainerStatus::ReadyToLoad->value, ContainerStatus::Loaded->value])],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'confirm_skip' => ['boolean'],
        ], ['occurred_at.before_or_equal' => 'This can\'t be in the future.']);

        $user = auth()->user();
        $ids = array_values(array_unique($data['ids']));
        $inQueue = LoadingQueue::loadable($user)->whereIn('containers.id', $ids)->pluck('containers.id')->all();
        if ($missing = array_diff($ids, $inQueue)) {
            $numbers = Container::query()->whereIn('id', $missing)->pluck('container_number')->implode(', ');
            abort(422, "Not cleared for loading: {$numbers}.");
        }

        $to = ContainerStatus::from($data['status']);
        if ($to === ContainerStatus::Loaded && empty($data['confirm_skip']) && ($skipped = LoadingQueue::skippedBy($ids, $user))) {
            return response()->json([
                'status' => 'confirm',
                'skipped' => $skipped,
                'message' => 'These arrived earlier and are still waiting: '.implode(', ', $skipped).'. Load out of order?',
            ], 409)->throwResponse();
        }

        $occurredAt = Carbon::parse($data['occurred_at'] ?? now());
        $remarks = $data['remarks'] ?? null;
        if (! empty($data['confirm_skip']) && $to === ContainerStatus::Loaded) {
            $remarks = trim('Loaded out of FIFO order. '.($remarks ?? ''));
        }

        $containers = Container::query()->with('bl')->whereIn('id', $ids)->get();
        DB::transaction(function () use ($containers, $to, $occurredAt, $user, $remarks): void {
            foreach ($containers as $container) {
                if ($container->status !== $to) {
                    $container->changeStatus($to, $occurredAt, $user, $remarks);
                }
            }
        });

        $count = $containers->count();
        ShRepository::storeLog('loading_queue_marked', "Marked {$count} container(s) {$to->label()}", $containers->first()->bl);

        return ['status' => 'success', 'updated' => $count, 'message' => "{$count} container(s) marked ".strtolower($to->label())];
    }

    /**
     * Positions are numbered over the whole queue first (inner query), so
     * searching or showing only "ready" never renumbers them.
     */
    private function listing(Builder $base, bool $byBl): Response
    {
        if ($blId = request()->integer('bl_id')) {
            $base->where('containers.bl_id', $blId);
        }
        if ($clientId = request()->integer('client_id')) {
            $base->where('bls.client_id', $clientId);
        }

        $query = Container::query()->fromSub($base->select(LoadingQueue::columns()), 'containers')->select('containers.*');
        if (request()->input('state') === 'ready') {
            $query->where('containers.status', ContainerStatus::ReadyToLoad->value);
        }
        if ($byBl) {
            $query->orderBy('containers.bl_number');
        }

        return $query->orderBy('containers.arrived_on')->orderBy('containers.id')
            ->with('bl:id,clearance_route,remarshalling_free_days,storage_free_days')
            ->tableResponse(['containers.container_number', 'containers.bl_number', 'containers.client']);
    }
}
