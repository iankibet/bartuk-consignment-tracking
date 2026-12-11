<?php

namespace App\Enums;

enum TransportLocationType: string
{
    case Port = 'port';
    case Icd = 'icd';
    case Cfs = 'cfs';
    case Yard = 'yard';
    case ClientSite = 'client_site';
    case ReturnDepot = 'return_depot';

    public function clearanceRoute(): ?ClearanceRoute
    {
        return match ($this) {
            self::Port => ClearanceRoute::Direct,
            self::Icd => ClearanceRoute::Icd,
            self::Cfs => ClearanceRoute::Cfs,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Port => 'Port',
            self::Icd => 'ICD',
            self::Cfs => 'CFS',
            self::Yard => 'Storage yard',
            self::ClientSite => 'Delivery site',
            self::ReturnDepot => 'Empty-return depot',
        };
    }
}
