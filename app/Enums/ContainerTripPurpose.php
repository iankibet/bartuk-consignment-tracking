<?php

namespace App\Enums;

enum ContainerTripPurpose: string
{
    case Delivery = 'delivery';
    case YardTransfer = 'yard_transfer';
    case EmptyReturn = 'empty_return';

    public function destinationRole(): TransportLocationType
    {
        return match ($this) {
            self::Delivery => TransportLocationType::ClientSite,
            self::YardTransfer => TransportLocationType::Yard,
            self::EmptyReturn => TransportLocationType::ReturnDepot,
        };
    }

    public function arrivalStatus(): ?ContainerStatus
    {
        return match ($this) {
            self::Delivery => ContainerStatus::Delivered,
            self::YardTransfer => null,
            self::EmptyReturn => ContainerStatus::EmptyReturned,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Delivery => 'Delivery',
            self::YardTransfer => 'Yard transfer',
            self::EmptyReturn => 'Empty return',
        };
    }
}
