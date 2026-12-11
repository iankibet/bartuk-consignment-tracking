<?php

namespace App\Services;

use App\Enums\ContainerStatus;
use App\Mail\DailyStatusReport;
use App\Models\Bl;
use App\Models\Container;
use App\Models\DailyReport;
use App\Models\DocumentType;
use App\Models\Setting;
use App\Models\StatusEvent;
use App\Models\User;
use App\Support\EventDescriber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The daily consignment status report per BL: builds a snapshot covering the
 * client's 8 required items (plus issues, documents and what changed since
 * the last report), emails it to the client's report addresses and logs it.
 */
class DailyReports
{
    /** Open BLs of active clients with the daily report switched on. */
    public static function openBls(): Builder
    {
        return Bl::query()
            ->where('daily_report_enabled', true)
            ->where('status', '!=', 'closed')
            ->whereHas('client', fn ($q) => $q->where('is_active', true));
    }

    /**
     * Everything the report shows, as plain data.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Bl $bl, ?Carbon $asOf = null): array
    {
        $asOf ??= now();
        $bl->loadMissing(['client', 'category', 'shippingLine', 'voyage', 'authorityReleases', 'charges']);
        $clock = ChargeClock::current();
        $previous = $bl->hasMany(DailyReport::class)->getQuery()->where('status', 'sent')->where('sent_at', '<', $asOf)->latest('sent_at')->first();
        $since = $previous?->sent_at ?? $asOf->copy()->subDay();

        $containers = $bl->containers()->with(Container::TRANSPORT_RELATIONS)->orderBy('container_number')->get()->each->setRelation('bl', $bl);
        $kpa = $bl->charges->where('authority', 'kpa');
        $types = $bl->bl_category_id
            ? DocumentType::query()->where('bl_category_id', $bl->bl_category_id)->where('is_active', true)->where('is_required', true)->orderBy('sort')->get()
            : collect();
        $haveTypes = $bl->documents()->pluck('document_type_id')->filter()->unique();

        return [
            'report_date' => $asOf->toDateString(),
            'generated_at' => $asOf->toIso8601String(),
            'since' => $since->toIso8601String(),
            'first_report' => $previous === null,
            'bl' => [
                'id' => $bl->id,
                'number' => $bl->bl_number,
                'client' => $bl->client?->name,
                'category' => $bl->category?->name,
                'status' => $bl->status_label,
                'route' => $bl->clearance_route_label.($bl->cfs_name ? " · {$bl->cfs_name}" : ''),
                'shipping_line' => $bl->shippingLine?->name,
                'vessel' => $bl->voyage ? "{$bl->voyage->vessel_name} / {$bl->voyage->voyage_number}" : null,
                'goods' => $bl->goods_description,
            ],
            // 1 & 2: vessel arrival
            'eta' => $bl->eta,
            'ata' => $bl->ata,
            // 3, 4 & 5: per container
            'containers' => $containers->map(fn (Container $c) => [
                'number' => $c->container_number,
                'size' => $c->size_type,
                'status' => $c->status_label,
                'location' => $c->location,
                'transport' => $c->transport,
                'discharged_at' => $c->discharged_at?->toDateString(),
                'arrived_at' => $c->arrived_icd_at?->toDateString(),
                'remarshalling_from' => $c->remarshalling_starts_on?->toDateString(),
                'remarshalling_state' => $clock->state($c, $c->remarshalling_starts_on, $asOf),
                'storage_from' => $c->storage_starts_on?->toDateString(),
                'storage_state' => $clock->state($c, $c->storage_starts_on, $asOf),
                'loaded_at' => $c->loaded_at?->toDateString(),
                'delivered_at' => $c->delivered_at?->toDateString(),
            ])->values()->all(),
            // 6: release by all authorities
            'released_at' => $bl->released_at?->toDateString(),
            'releases' => $bl->authorityReleases->map(fn ($r) => [
                'authority' => $r->authority_label, 'released_at' => $r->released_at?->toDateString(), 'reference' => $r->reference,
            ])->values()->all(),
            // 7: KPA charges
            'kpa_status' => $bl->kpa_charges_status,
            'kpa_totals' => $kpa->groupBy('currency')->map(fn ($rows, $currency) => [
                'currency' => $currency,
                'assessed' => round((float) $rows->sum('amount'), 2),
                'paid' => round((float) $rows->where('status', 'paid')->sum('amount'), 2),
            ])->values()->all(),
            // 8: ready for loading, in arrival order
            'ready_to_load' => LoadingQueue::forBl($bl->id)->values()->map(fn (Container $c, int $i) => [
                'position' => $i + 1,
                'number' => $c->container_number,
                'arrived_on' => $c->arrived_on,
                'marked_ready' => $c->status === ContainerStatus::ReadyToLoad,
            ])->all(),
            'issues' => $bl->issues()->where('status', 'open')->orderBy('raised_at')->get()->map(fn ($i) => [
                'kind' => $i->kind, 'title' => $i->title, 'details' => $i->details, 'raised_at' => $i->raised_at?->toDateString(),
            ])->all(),
            'requested_documents' => $requested = $bl->documentRequests()->where('status', 'open')->pluck('type_name')->all(),
            // required and not uploaded, leaving out those already asked for above
            'missing_documents' => $types->reject(fn ($t) => $haveTypes->contains($t->id) || in_array($t->name, $requested, true))->pluck('name')->values()->all(),
            'changes' => self::changes($bl, $containers, $since, $asOf),
        ];
    }

    /**
     * Send (or log as skipped) the report for one BL.
     * $scheduled: the daily run, which never sends a BL twice on the same day.
     */
    public static function send(Bl $bl, ?User $by = null, bool $scheduled = false): ?DailyReport
    {
        $today = now()->toDateString();
        if ($scheduled && DailyReport::query()->where('bl_id', $bl->id)->whereDate('report_date', $today)->where('status', 'sent')->exists()) {
            return null;
        }

        $snapshot = self::snapshot($bl);
        $recipients = self::recipients($bl);
        $report = new DailyReport([
            'bl_id' => $bl->id, 'client_id' => $bl->client_id, 'report_date' => $today,
            'snapshot' => $snapshot, 'sent_to' => $recipients, 'sent_by' => $by?->id,
        ]);

        if ($recipients === []) {
            $report->fill(['status' => 'skipped', 'error' => 'The client has no report email addresses.'])->save();

            return $report;
        }

        try {
            $mail = Mail::to($recipients);
            if ($bcc = Setting::get('daily_report.bcc')) {
                $mail->bcc($bcc);
            }
            $mail->send(new DailyStatusReport($snapshot));
            $report->fill(['status' => 'sent', 'sent_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
            $report->fill(['status' => 'failed', 'error' => $e->getMessage()])->save();
        }

        return $report;
    }

    /** @return array<int, string> the client's report addresses, else its main email */
    public static function recipients(Bl $bl): array
    {
        $client = $bl->client;
        $emails = array_values(array_filter($client?->report_emails ?? []));

        return $emails ?: array_values(array_filter([$client?->email]));
    }

    /**
     * What changed on the BL and its containers since the last report.
     *
     * @param  Collection<int, Container>  $containers
     * @return array<int, array{at: string, text: string, container: ?string}>
     */
    private static function changes(Bl $bl, $containers, Carbon $since, Carbon $until): array
    {
        $numbers = $containers->pluck('container_number', 'id');

        return StatusEvent::query()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', $bl->getMorphClass())->where('subject_id', $bl->id))
                ->orWhere(fn ($q) => $q->where('subject_type', (new Container)->getMorphClass())->whereIn('subject_id', $numbers->keys())))
            ->where('created_at', '>', $since)->where('created_at', '<=', $until)
            ->orderBy('occurred_at')->orderBy('id')
            ->get()
            ->map(function (StatusEvent $e) use ($numbers, $bl) {
                $forContainer = $e->subject_type !== $bl->getMorphClass();

                return [
                    'at' => $e->occurred_at->toIso8601String(),
                    'text' => EventDescriber::describe($e, $forContainer),
                    'container' => $forContainer ? $numbers[$e->subject_id] ?? null : null,
                    'remarks' => $e->remarks,
                ];
            })->values()->all();
    }
}
