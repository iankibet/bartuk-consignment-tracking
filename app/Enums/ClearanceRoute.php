<?php

namespace App\Enums;

enum ClearanceRoute: string
{
    case Icd = 'icd';
    case Cfs = 'cfs';
    case Direct = 'direct';

    public function label(): string
    {
        return match ($this) {
            self::Icd => 'ICD (via SGR)',
            self::Cfs => 'CFS storage',
            self::Direct => 'Direct clearance (Mombasa)',
        };
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $r) => ['value' => $r->value, 'label' => $r->label()], self::cases());
    }
}
