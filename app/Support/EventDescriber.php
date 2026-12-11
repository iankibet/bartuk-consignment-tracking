<?php

namespace App\Support;

use App\Enums\Authority;
use App\Enums\BlStatus;
use App\Enums\ContainerStatus;
use App\Models\StatusEvent;
use Illuminate\Support\Carbon;

/**
 * One plain-English line per history event (the same wording as the BL page),
 * for the "changes since the last report" part of the daily report.
 */
class EventDescriber
{
    private const DATE_FIELDS = [
        'discharged_at' => 'Discharge date', 'railed_at' => 'Railed date', 'arrived_icd_at' => 'Arrival date',
        'ready_for_loading_at' => 'Ready date', 'loaded_at' => 'Loaded date', 'delivered_at' => 'Delivery date',
        'empty_returned_at' => 'Empty return date',
    ];

    private const KPA = ['not_assessed' => 'not assessed', 'assessed' => 'assessed, unpaid', 'partially_paid' => 'partly paid', 'paid' => 'paid'];

    public static function describe(StatusEvent $event, bool $forContainer = false): string
    {
        $to = $event->to_value;

        return match ($event->field) {
            'status' => $forContainer
                ? (ContainerStatus::tryFrom((string) $to)?->label() ?? (string) $to)
                : (BlStatus::tryFrom((string) $to)?->label() ?? (string) $to),
            'transport' => (string) $to,
            'authority_release' => $to
                ? self::authority($event->from_value).' released ('.self::date($to).')'
                : self::authority($event->from_value).' release cleared',
            'released_at' => $to ? 'Released by all authorities' : 'No longer fully released',
            'kpa_charges_status' => 'KPA charges '.(self::KPA[$to] ?? $to),
            'issue_raised' => ($event->from_value === 'hold' ? 'Hold raised: ' : 'Issue raised: ').$to,
            'issue_resolved' => 'Resolved: '.$to,
            'issue_reopened' => 'Reopened: '.$to,
            'document_uploaded' => "{$event->from_value} received",
            'document_deleted' => "{$event->from_value} removed",
            'document_receipt_recorded' => "{$event->from_value} received (no file attached)",
            'document_receipt_removed' => "Receipt removed for {$event->from_value}",
            'document_requested' => "Requested from you: {$to}",
            'document_request_cancelled' => "Request withdrawn: {$to}",
            default => isset(self::DATE_FIELDS[$event->field])
                ? self::DATE_FIELDS[$event->field].' corrected to '.self::date($to)
                : "{$event->field}: {$to}",
        };
    }

    private static function authority(?string $value): string
    {
        return Authority::tryFrom((string) $value)?->label() ?? (string) $value;
    }

    private static function date(?string $value): string
    {
        return $value ? Carbon::parse($value)->format('j M Y') : '—';
    }
}
