<?php

namespace Database\Seeders;

use App\Enums\FeeType;
use App\Models\AgeCategory;
use App\Models\Grade;
use App\Models\Region;
use App\Models\Season;
use App\Models\WeightCategory;
use Illuminate\Database\Seeder;

/**
 * Valeurs de départ des paramètres, aussi utilisables en production :
 * php artisan db:seed --class=ReferenceDataSeeder
 * Relancer cette commande n'écrase jamais une valeur déjà modifiée.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CompetitionLevelSeeder::class);

        $regions = [
            'ADA' => 'Adamaoua', 'CEN' => 'Centre', 'EST' => 'Est', 'EXN' => 'Extrême-Nord', 'LIT' => 'Littoral',
            'NOR' => 'Nord', 'NOU' => 'Nord-Ouest', 'OUE' => 'Ouest', 'SUD' => 'Sud', 'SOU' => 'Sud-Ouest',
        ];
        foreach (array_keys($regions) as $i => $code) {
            Region::firstOrCreate(['code' => $code], ['name' => $regions[$code], 'position' => $i]);
        }

        $belts = ['Blanche', 'Jaune', 'Orange', 'Verte', 'Bleue', 'Marron'];
        foreach ($belts as $i => $belt) {
            Grade::firstOrCreate(['name' => $i === 5 ? '1er kyu' : (6 - $i).'e kyu'], ['belt' => $belt, 'position' => $i]);
        }
        for ($dan = 1; $dan <= 8; $dan++) {
            Grade::firstOrCreate(
                ['name' => $dan === 1 ? '1er dan' : "{$dan}e dan"],
                ['belt' => $dan <= 5 ? 'Noire' : 'Rouge et blanche', 'position' => 5 + $dan],
            );
        }

        // Tranches des maquettes, à confirmer par la fédération.
        $ages = [
            ['Benjamins', 11, 12, false], ['Minimes', 13, 14, false], ['Cadets (U18)', 15, 17, true],
            ['Juniors (U21)', 15, 20, true], ['Seniors', 15, null, true], ['Vétérans', 30, null, true],
        ];
        foreach ($ages as $i => [$name, $min, $max, $ranked]) {
            AgeCategory::firstOrCreate(['name' => $name], ['min_age' => $min, 'max_age' => $max, 'ranked' => $ranked, 'position' => $i]);
        }

        if (($seniors = AgeCategory::firstWhere('name', 'Seniors')) && WeightCategory::doesntExist()) {
            $position = 0;
            foreach (['M' => [60, 66, 73, 81, 90, 100], 'F' => [48, 52, 57, 63, 70, 78]] as $sex => $limits) {
                foreach ([...$limits, end($limits)] as $i => $limit) {
                    WeightCategory::create([
                        'age_category_id' => $seniors->id, 'sex' => $sex, 'limit_kg' => $limit,
                        'is_over' => $i === count($limits), 'position' => $position++,
                    ]);
                }
            }
        }

        if (Season::doesntExist()) {
            $year = today()->month >= 9 ? today()->year : today()->year - 1;
            $season = Season::create(['name' => $year.'-'.($year + 1), 'starts_on' => "$year-09-01", 'ends_on' => ($year + 1).'-08-31']);
            // Inactifs et à zéro : seule la fédération fixe ses tarifs.
            foreach (FeeType::cases() as $type) {
                $season->fees()->create(['type' => $type]);
            }
        }
    }
}
