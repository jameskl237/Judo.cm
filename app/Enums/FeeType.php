<?php

namespace App\Enums;

enum FeeType: string
{
    case AthleteLicence = 'athlete_licence';
    case YouthLicence = 'youth_licence';
    case CoachLicence = 'coach_licence';
    case RefereeLicence = 'referee_licence';
    case ClubAffiliation = 'club_affiliation';
    case CompetitionEntry = 'competition_entry';

    public function label(): string
    {
        return match ($this) {
            self::AthleteLicence => 'Licence athlète',
            self::YouthLicence => 'Licence athlète jeune',
            self::CoachLicence => 'Licence coach',
            self::RefereeLicence => 'Licence arbitre',
            self::ClubAffiliation => 'Affiliation club',
            self::CompetitionEntry => 'Engagement compétition',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::AthleteLicence => 'Seniors, juniors, cadets',
            self::YouthLicence => 'Moins de 15 ans',
            self::CoachLicence => 'Diplôme vérifié',
            self::RefereeLicence => 'Grade arbitral requis',
            self::ClubAffiliation => 'Par saison',
            self::CompetitionEntry => 'Par défaut, modifiable par événement',
        };
    }
}
