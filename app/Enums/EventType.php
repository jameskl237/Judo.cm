<?php

namespace App\Enums;

enum EventType: string
{
    case Competition = 'competition';
    case DanExam = 'dan_exam';
    case Seminar = 'seminar';
    case Meeting = 'meeting';

    public function label(): string
    {
        return match ($this) {
            self::Competition => 'Compétition',
            self::DanExam => 'Passage de DAN',
            self::Seminar => 'Séminaire',
            self::Meeting => 'Réunion fédérale',
        };
    }
}
