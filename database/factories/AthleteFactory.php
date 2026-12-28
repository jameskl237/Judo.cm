<?php

namespace Database\Factories;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\Grade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Athlete>
 */
class AthleteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'club_id' => Club::factory(),
            'grade_id' => fn () => Grade::firstOrCreate(['name' => '1er dan'], ['belt' => 'Noire'])->id,
            'last_name' => fake()->unique()->lastName(),
            'first_name' => fake()->firstName(),
            'birth_date' => '2000-05-10',
            'sex' => 'M',
            'consented_at' => now(),
        ];
    }
}
