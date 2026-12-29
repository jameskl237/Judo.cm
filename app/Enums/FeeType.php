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
            self::AthleteLicence => __('Licence athlète'),
            self::YouthLicence => __('Licence athlète jeune'),
            self::CoachLicence => __('Licence coach'),
            self::RefereeLicence => __('Licence arbitre'),
            self::ClubAffiliation => __('Affiliation club'),
            self::CompetitionEntry => __('Engagement compétition'),
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::AthleteLicence => __('Seniors, juniors, cadets'),
            self::YouthLicence => __('Moins de 15 ans'),
            self::CoachLicence => __('Diplôme vérifié'),
            self::RefereeLicence => __('Grade arbitral requis'),
            self::ClubAffiliation => __('Par saison'),
            self::CompetitionEntry => __('Par défaut, modifiable par événement'),
        };
    }
}
