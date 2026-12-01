<?php

namespace App\Enums;

/** Authorities that may have to release a BL (which ones depends on the goods). */
enum Authority: string
{
    case KraCustoms = 'kra_customs';
    case Kebs = 'kebs';
    case Kephis = 'kephis';
    case Ppb = 'ppb';
    case PortHealth = 'port_health';
    case Kpa = 'kpa';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::KraCustoms => 'KRA Customs',
            self::Kebs => 'KEBS',
            self::Kephis => 'KEPHIS',
            self::Ppb => 'Pharmacy & Poisons Board',
            self::PortHealth => 'Port Health',
            self::Kpa => 'KPA',
            self::Other => 'Other',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $a) => ['value' => $a->value, 'label' => $a->label()], self::cases());
    }
}
