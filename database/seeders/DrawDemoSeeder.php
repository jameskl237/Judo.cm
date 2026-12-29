<?php

namespace Database\Seeders;

use App\Enums\EntryStatus;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Region;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Events\EventService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Une compétition prête pour les tirages, ajoutée à une base de test sans rien effacer :
 * php artisan db:seed --class=DrawDemoSeeder
 */
class DrawDemoSeeder extends Seeder
{
    /** Limite de poids => nombre d'athlètes pesés : exempts, tableau complet, poule, vainqueur seul. */
    private const CATEGORIES = [60 => 11, 66 => 8, 73 => 4, 81 => 1];

    private const NAMES = ['Mballa', 'Ngono', 'Essomba', 'Fotso', 'Kamga', 'Tchoumi', 'Ndongo', 'Abega', 'Njoya', 'Talla', 'Atangana', 'Owona'];

    public function run(EventService $events): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('Données de test : refusées hors du poste de développement.');

            return;
        }

        DB::transaction(function () use ($events) {
            $agent = User::where('email', 'agent@judo.test')->firstOrFail();
            $clubs = Club::where('active', true)->orderBy('name')->take(4)->get();
            $weights = WeightCategory::where(['sex' => 'M', 'is_over' => false])->whereIn('limit_kg', array_keys(self::CATEGORIES))->whereRelation('ageCategory', 'name', 'Seniors')->get();
            $tomorrow = today()->addDay()->toDateString();
            $event = $events->publish($agent, $events->create($agent, [
                'type' => 'competition', 'title' => 'Tournoi de démonstration', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
                'starts_on' => $tomorrow, 'ends_on' => $tomorrow, 'entry_deadline' => today()->toDateString(), 'categories' => $weights->pluck('id')->all(),
            ]));

            foreach ($event->categories as $category) {
                foreach (range(1, self::CATEGORIES[$category->limit_kg]) as $n) {
                    $club = $clubs[$n % $clubs->count()];
                    $entry = (new Entry)->forceFill([
                        'event_id' => $event->id, 'event_category_id' => $category->id, 'club_id' => $club->id, 'function' => 'athlete', 'status' => EntryStatus::Validated, 'video_consented_at' => now(),
                        'athlete_id' => Athlete::factory()->create(['club_id' => $club->id, 'sex' => 'M', 'last_name' => self::NAMES[$n - 1], 'first_name' => "Test {$category->limit_kg}"])->id,
                    ]);
                    $entry->save();
                    (new WeighIn)->forceFill([
                        'entry_id' => $entry->id, 'event_category_id' => $category->id, 'weighed_by_id' => $agent->id, 'weight_kg' => $category->limit_kg - 0.5, 'decision' => 'compliant',
                    ])->save();
                }
            }
        });
    }
}
