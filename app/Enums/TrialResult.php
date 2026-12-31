<?php

namespace App\Enums;

/** Résultat d'une épreuve d'un passage de DAN (ACA-07). */
enum TrialResult: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Passed => __('Réussie'),
            self::Failed => __('Non réussie'),
            self::Absent => __('Absent'),
        };
    }
}
