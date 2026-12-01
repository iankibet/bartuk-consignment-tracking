<?php

namespace App\Support;

/**
 * ISO 6346 container numbers: 3-letter owner code + equipment category
 * (U, J or Z) + 6-digit serial + check digit, e.g. CSQU3054383.
 */
class ContainerNumber
{
    public static function normalize(string $value): string
    {
        return strtoupper(preg_replace('/[\s\-\/]/', '', $value) ?? '');
    }

    public static function isWellFormed(string $number): bool
    {
        return (bool) preg_match('/^[A-Z]{3}[UJZ]\d{7}$/', $number);
    }

    public static function checkDigit(string $number): int
    {
        // letter values skip multiples of 11: A=10, B=12, ..., K=21, ... Z=38
        $values = [];
        $v = 10;
        foreach (range('A', 'Z') as $letter) {
            if ($v % 11 === 0) {
                $v++;
            }
            $values[$letter] = $v++;
        }

        $sum = 0;
        foreach (str_split(substr($number, 0, 10)) as $i => $char) {
            $sum += (ctype_digit($char) ? (int) $char : $values[$char]) * (2 ** $i);
        }

        return $sum % 11 % 10;
    }

    public static function isValid(string $number): bool
    {
        return self::isWellFormed($number) && self::checkDigit($number) === (int) $number[10];
    }
}
