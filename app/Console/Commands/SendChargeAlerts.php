<?php

namespace App\Console\Commands;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Models\User;
use App\Services\ChargeClock;
use App\Services\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Warn agent staff and admins before remarshalling/storage charges start on
 * containers still at the port/ICD/CFS. One message per BL; each start date
 * is warned about once (re-warned only if the date moves).
 */
class SendChargeAlerts extends Command
{
    protected $signature = 'cts:charge-alerts';

    protected $description = 'Warn staff before remarshalling/storage charges start';

    public function handle(): int
    {
        $clock = ChargeClock::current();
        $today = now()->startOfDay();
        $until = $today->copy()->addDays((int) ($clock->settings['alert_days_before'] ?? 2));

        $due = Container::query()
            ->whereNotIn('status', array_map(fn (ContainerStatus $s) => $s->value, ChargeClock::OUT_STATUSES))
            ->where(function ($q) use ($today, $until): void {
                foreach (['remarshalling', 'storage'] as $type) {
                    $q->orWhere(fn ($q) => $q->whereBetween("{$type}_starts_on", [$today->toDateString(), $until->toDateString()])
                        ->where(fn ($q) => $q->whereNull("{$type}_alerted_for")->orWhereColumn("{$type}_alerted_for", '!=', "{$type}_starts_on")));
                }
            })
            ->with('bl.client')
            ->get();

        if ($due->isEmpty()) {
            $this->info('No charges starting soon.');

            return self::SUCCESS;
        }

        $recipients = User::query()->whereIn('role', [...User::ADMIN_ROLES, User::ROLE_STAFF])->get();

        foreach ($due->groupBy('bl_id') as $containers) {
            $bl = $containers->first()->bl;
            $lines = [];
            foreach ($containers as $container) {
                foreach (['remarshalling', 'storage'] as $type) {
                    $start = $container->{"{$type}_starts_on"};
                    if ($start && $start->betweenIncluded($today, $until) && ! $container->{"{$type}_alerted_for"}?->equalTo($start)) {
                        $lines[] = "- {$container->container_number}: {$type} from {$this->when($start, $today)}";
                        $container->{"{$type}_alerted_for"} = $start->toDateString();
                    }
                }
                $container->saveQuietly();
            }

            if ($recipients->isNotEmpty() && $lines) {
                Notifier::send('charges_starting_soon', $recipients, [
                    'bl_number' => $bl->bl_number,
                    'client' => $bl->client?->name,
                    'count' => $containers->count(),
                    'details' => implode("\n", $lines),
                    'bl_id' => $bl->id,
                ]);
            }
            $this->line("BL {$bl->bl_number}: ".count($lines).' warning(s)');
        }

        return self::SUCCESS;
    }

    private function when(Carbon $start, Carbon $today): string
    {
        $days = (int) $today->diffInDays($start);

        return $start->format('D j M').match ($days) {
            0 => ' (today)',
            1 => ' (tomorrow)',
            default => " (in {$days} days)",
        };
    }
}
