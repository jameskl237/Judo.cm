<?php

namespace App\Enums;

/** Décision pour un candidat, déduite de ses épreuves (ACA-07). */
enum ExamOutcome: string
{
    case Admitted = 'admitted';
    case Rejected = 'rejected';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Admitted => __('Admis'),
            self::Rejected => __('Non admis'),
            self::Absent => __('Absent'),
        };
    }
}
