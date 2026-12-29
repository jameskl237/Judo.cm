<?php

namespace Database\Seeders;

use App\Models\CompetitionLevel;
use Illuminate\Database\Seeder;

/** Barème provisoire du classement national, à valider par la fédération. Un barème déjà saisi n'est jamais modifié. */
class CompetitionLevelSeeder extends Seeder
{
    public function run(): void
    {
        if (CompetitionLevel::exists()) {
            return;
        }

        foreach (['Championnat national' => [100, 70, 50, 30, 15], 'Compétition régionale' => [50, 35, 25, 15, 8], 'Autre tournoi' => [30, 21, 15, 9, 5]] as $name => $points) {
            CompetitionLevel::create(['name' => $name, ...array_combine(['points_1', 'points_2', 'points_3', 'points_5', 'points_7'], $points), 'valid_months' => 12, 'position' => CompetitionLevel::count()]);
        }
    }
}
