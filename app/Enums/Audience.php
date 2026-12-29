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
            self::Clubs => __('Responsables de club'),
            self::Coaches => __('Coachs'),
            self::Referees => __('Arbitres'),
            self::Staff => __('Staff technique'),
            self::Athletes => __('Athlètes'),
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
