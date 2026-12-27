<?php

namespace App\Services\Identity;

final class PhoneNumber
{
    /** Normalise au format international ; un numéro à 9 chiffres est camerounais. */
    public static function normalize(?string $value): ?string
    {
        $value = preg_replace('/[\s.\-()]/', '', (string) $value);

        return match (true) {
            preg_match('/^[26]\d{8}$/', $value) === 1 => '+237'.$value,
            preg_match('/^00[1-9]\d{7,14}$/', $value) === 1 => '+'.substr($value, 2),
            preg_match('/^237[26]\d{8}$/', $value) === 1 => '+'.$value,
            preg_match('/^\+[1-9]\d{7,14}$/', $value) === 1 => $value,
            default => null,
        };
    }
}
