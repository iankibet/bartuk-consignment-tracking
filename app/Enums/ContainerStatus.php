<?php

namespace App\Enums;

/**
 * Container lifecycle. Which steps apply depends on the clearance route:
 *   ICD:    on vessel → discharged → railed to ICD → at ICD → ready → loaded → delivered → empty returned → closed
 *   CFS:    on vessel → discharged → at CFS → ready → ...
 *   Direct: on vessel → discharged → ready → ...
 * Moving to a status also sets its date column when it has one.
 */
enum ContainerStatus: string
{
    case OnVessel = 'on_vessel';
    case Discharged = 'discharged';
    case RailedToIcd = 'railed_to_icd';
    case AtIcd = 'at_icd';
    case AtCfs = 'at_cfs';
    case ReadyToLoad = 'ready_to_load';
    case Loaded = 'loaded';
    case Delivered = 'delivered';
    case EmptyReturned = 'empty_returned';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::OnVessel => 'On vessel',
            self::Discharged => 'Discharged at Mombasa',
            self::RailedToIcd => 'Railed to ICD',
            self::AtIcd => 'At ICD',
            self::AtCfs => 'At CFS',
            self::ReadyToLoad => 'Ready for loading',
            self::Loaded => 'Loaded on truck',
            self::Delivered => 'Delivered to factory',
            self::EmptyReturned => 'Empty returned',
            self::Closed => 'Closed',
        };
    }

    /** The date column this status stamps, if any. */
    public function dateColumn(): ?string
    {
        return match ($this) {
            self::Discharged => 'discharged_at',
            self::RailedToIcd => 'railed_at',
            self::AtIcd, self::AtCfs => 'arrived_icd_at',
            self::ReadyToLoad => 'ready_for_loading_at',
            self::Loaded => 'loaded_at',
            self::Delivered => 'delivered_at',
            self::EmptyReturned => 'empty_returned_at',
            default => null,
        };
    }

    /** Where the box physically is in this status. */
    public function location(ClearanceRoute $route): string
    {
        return match ($this) {
            self::OnVessel => 'On vessel',
            self::Discharged => 'Mombasa port',
            self::RailedToIcd => 'On SGR to ICD',
            self::AtIcd => 'ICD',
            self::AtCfs => 'CFS',
            self::ReadyToLoad => match ($route) {
                ClearanceRoute::Icd => 'ICD',
                ClearanceRoute::Cfs => 'CFS',
                ClearanceRoute::Direct => 'Mombasa port',
            },
            self::Loaded => 'On the road',
            self::Delivered => 'Factory',
            self::EmptyReturned, self::Closed => 'Empty returned',
        };
    }

    /** @return array<int, self> the steps for a clearance route, in order */
    public static function stepsFor(?ClearanceRoute $route): array
    {
        if ($route === null) {
            return [self::OnVessel, self::Discharged];
        }

        return array_values(array_filter(self::cases(), fn (self $s) => match ($s) {
            self::RailedToIcd, self::AtIcd => $route === ClearanceRoute::Icd,
            self::AtCfs => $route === ClearanceRoute::Cfs,
            default => true,
        }));
    }

    public static function optionsForRoute(?ClearanceRoute $route): array
    {
        return array_map(fn (self $status) => ['value' => $status->value, 'label' => $status->label()], self::stepsFor($route));
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(?ClearanceRoute $route = null): array
    {
        $cases = $route ? self::stepsFor($route) : self::cases();

        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], $cases);
    }
}
