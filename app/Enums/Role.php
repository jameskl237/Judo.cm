<?php

namespace App\Enums;

enum Role: string
{
    case Administrator = 'administrator';
    case President = 'president';
    case FederationAgent = 'federation_agent';
    case TechnicalStaff = 'technical_staff';
    case Expert = 'expert';
    case ClubManager = 'club_manager';
    case Referee = 'referee';
    case Coach = 'coach';
    case Athlete = 'athlete';
    case Buyer = 'buyer';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => __('Administrateur'),
            self::President => __('Président'),
            self::FederationAgent => __('Agent fédération'),
            self::TechnicalStaff => __('Staff technique'),
            self::Expert => __('Expert'),
            self::ClubManager => __('Responsable de club'),
            self::Referee => __('Arbitre'),
            self::Coach => __('Coach'),
            self::Athlete => __('Athlète'),
            self::Buyer => __('Client acheteur'),
        };
    }

    /** Rôles fédéraux : double authentification obligatoire (NF-08). */
    public function isFederal(): bool
    {
        return in_array($this, [self::Administrator, self::President, self::FederationAgent], true);
    }

    public function scopeType(): ScopeType
    {
        return match ($this) {
            self::Administrator, self::President, self::FederationAgent, self::Expert => ScopeType::Federation,
            self::TechnicalStaff => ScopeType::Event,
            self::ClubManager, self::Coach => ScopeType::Club,
            self::Referee, self::Athlete, self::Buyer => ScopeType::Own,
        };
    }

    /** Matrice des droits, chapitre 02 du cahier des charges. */
    public function level(Module $module): AccessLevel
    {
        // Ordre : Admin, Athlètes, Événements, Compétition, Vidéo, Académie, Boutique
        $row = match ($this) {
            self::Administrator => 'GGGGGGG',
            self::President => 'GGGGCCG',
            self::FederationAgent => 'GGGGCCC',
            self::TechnicalStaff => 'CCCGGGC',
            self::Expert => '-CCCCGC',
            self::ClubManager => 'EEECCCE',
            self::Referee => '-CCECCE',
            // Absent de la matrice : droits du public en attendant la décision de la fédération.
            self::Coach => '-CCCCCE',
            self::Athlete => '-ECCCEE',
            self::Buyer => '------E',
        };

        return AccessLevel::fromLetter($row[array_search($module, Module::cases(), true)]);
    }
}
