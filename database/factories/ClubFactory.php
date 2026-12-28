<?php

namespace Database\Factories;

use App\Models\Club;
use App\Models\Region;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Club>
 */
class ClubFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'region_id' => fn () => Region::firstOrCreate(['code' => 'LIT'], ['name' => 'Littoral'])->id,
            'name' => 'Club '.fake()->unique()->lastName(),
            'city' => 'Douala',
        ];
    }
}
