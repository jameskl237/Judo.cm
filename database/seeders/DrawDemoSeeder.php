<?php

namespace Database\Seeders;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Licence;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Events\DesignationService;
use App\Services\Events\EventService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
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
            // Aujourd'hui et demain : les combats s'appellent le jour prévu.
            $today = Event::today();
            $event = $events->publish($agent, $events->create($agent, [
                'type' => 'competition', 'title' => 'Tournoi de démonstration', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
                'starts_on' => $today, 'ends_on' => CarbonImmutable::parse($today)->addDay()->toDateString(), 'entry_deadline' => $today, 'categories' => $weights->pluck('id')->all(),
            ]));

            $this->designate($event, $clubs);

            foreach ($event->categories as $category) {
                foreach (range(1, self::CATEGORIES[$category->limit_kg]) as $n) {
                    $club = $clubs[$n % $clubs->count()];
                    $entry = (new Entry)->forceFill([
                        'event_id' => $event->id, 'event_category_id' => $category->id, 'club_id' => $club->id, 'function' => 'athlete', 'status' => EntryStatus::Validated, 'video_consented_at' => now(),
                        'athlete_id' => (Athlete::firstWhere($name = ['last_name' => self::NAMES[$n - 1], 'first_name' => "Test {$category->limit_kg}"])
                            ?? Athlete::factory()->create([...$name, 'club_id' => $club->id, 'sex' => 'M']))->id,
                    ]);
                    $entry->save();
                    (new WeighIn)->forceFill([
                        'entry_id' => $entry->id, 'event_category_id' => $category->id, 'weighed_by_id' => $agent->id, 'weight_kg' => $category->limit_kg - 0.5, 'decision' => 'compliant',
                    ])->save();
                }
            }
        });
    }

    /** Le staff et six arbitres licenciés dans trois clubs, pour organiser les combats. @param Collection<int, Club> $clubs */
    private function designate(Event $event, Collection $clubs): void
    {
        $designations = app(DesignationService::class);
        $president = User::where('email', 'president@judo.test')->firstOrFail();
        $season = Season::whereDate('starts_on', '<=', $event->starts_on)->whereDate('ends_on', '>=', $event->starts_on)->firstOrFail();
        $designations->designate($president, $event, ['user_id' => User::where('email', 'staff@judo.test')->firstOrFail()->id, 'role' => 'technical_staff', 'position' => 'Responsable des combats']);

        foreach (['Biloa', 'Ekani', 'Manga', 'Nkolo', 'Sadou', 'Tamo'] as $n => $name) {
            $referee = User::firstWhere('email', $email = 'arbitre'.($n + 1).'@judo.test') ?? User::factory()->role(Role::Referee)->create([
                'last_name' => $name, 'first_name' => 'Arbitre', 'email' => $email, 'password' => 'judocm2026',
            ]);
            Licence::where(['user_id' => $referee->id, 'season_id' => $season->id])->exists() || (new Licence)->forceFill([
                'user_id' => $referee->id, 'club_id' => $clubs[$n % min(3, $clubs->count())]->id, 'season_id' => $season->id, 'function' => 'referee', 'amount' => 0, 'status' => 'validated',
            ])->save();
            $designations->designate($president, $event, ['user_id' => $referee->id, 'role' => 'referee']);
        }
    }
}
