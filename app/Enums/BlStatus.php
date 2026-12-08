<?php

namespace App\Enums;

/**
 * BL lifecycle, in order. Staff move a BL forward (or back, to correct a
 * mistake); every move is recorded in status_events.
 */
enum BlStatus: string
{
    case AwaitingDocuments = 'awaiting_documents';
    case DocsReceived = 'docs_received';
    case EntryLodged = 'entry_lodged';
    case VesselExpected = 'vessel_expected';
    case Arrived = 'arrived';
    case Discharged = 'discharged';
    case Released = 'released';
    case KpaPaid = 'kpa_paid';
    case DeliveryOrder = 'delivery_order';
    case Cleared = 'cleared';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingDocuments => 'Awaiting documents',
            self::DocsReceived => 'Documents received',
            self::EntryLodged => 'IDF / entry lodged',
            self::VesselExpected => 'Vessel expected',
            self::Arrived => 'Vessel arrived',
            self::Discharged => 'Discharged',
            self::Released => 'Released by authorities',
            self::KpaPaid => 'KPA charges paid',
            self::DeliveryOrder => 'Delivery order received',
            self::Cleared => 'Cleared',
            self::Closed => 'Closed',
        };
    }

    public function position(): int
    {
        return array_search($this, self::cases(), true);
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
