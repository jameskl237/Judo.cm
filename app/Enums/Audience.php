<?php

namespace App\Enums;

/** Groupes de destinataires d'une annonce (ADM-11). */
enum Audience: string
{
    case Clubs = 'clubs';
    case Coaches = 'coaches';
    case Referees = 'referees';
    case Staff = 'staff';
    case Athletes = 'athletes';

    public function label(): string
    {
        return match ($this) {
            self::Clubs => 'Responsables de club',
            self::Coaches => 'Coachs',
            self::Referees => 'Arbitres',
            self::Staff => 'Staff technique',
            self::Athletes => 'Athlètes',
        };
    }

    public function role(): Role
    {
        return match ($this) {
            self::Clubs => Role::ClubManager,
            self::Coaches => Role::Coach,
            self::Referees => Role::Referee,
            self::Staff => Role::TechnicalStaff,
            self::Athletes => Role::Athlete,
        };
    }
}
