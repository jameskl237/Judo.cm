<?php

namespace App\Enums;

enum EventType: string
{
    case Competition = 'competition';
    case DanExam = 'dan_exam';
    case Seminar = 'seminar';
    case Meeting = 'meeting';

    /** Une réunion fédérale ne reçoit que des coachs et des arbitres. */
    public function acceptsAthletes(): bool
    {
        return $this !== self::Meeting;
    }

    /** Une compétition ne fait payer que les athlètes ; ailleurs, chaque personne engagée paie. */
    public function charges(LicenceFunction $function): bool
    {
        return $this !== self::Competition || $function === LicenceFunction::Athlete;
    }

    public function label(): string
    {
        return match ($this) {
            self::Competition => __('Compétition'),
            self::DanExam => __('Passage de DAN'),
            self::Seminar => __('Séminaire'),
            self::Meeting => __('Réunion fédérale'),
        };
    }
}
