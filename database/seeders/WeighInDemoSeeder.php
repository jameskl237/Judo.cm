<?php

namespace Database\Seeders;

use App\Models\Athlete;
use App\Models\Club;
use App\Models\Event;
use App\Models\Grade;
use App\Models\Region;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Events\CategoryChangeService;
use App\Services\Events\DesignationService;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Federation\LicenceService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Des athlètes licenciés et engagés, à peser puis à tirer, ajoutés à une base de test sans rien effacer :
 * php artisan db:seed --class=WeighInDemoSeeder
 */
class WeighInDemoSeeder extends Seeder
{
    private const TITLE = 'Open de démonstration';

    /** [sexe, limite de poids, nombre d'athlètes] : tableaux avec et sans exempts, et poules. */
    private const CATEGORIES = [['M', 60, 6], ['M', 66, 8], ['M', 73, 11], ['M', 81, 4], ['F', 52, 5], ['F', 57, 7], ['F', 63, 3]];

    private const LAST_NAMES = ['Mballa', 'Ngono', 'Essomba', 'Fotso', 'Kamga', 'Tchoumi', 'Ndongo', 'Abega', 'Njoya', 'Talla', 'Atangana', 'Owona', 'Etoundi', 'Nkoulou'];

    private const FIRST_NAMES = [
        'M' => ['Patrick', 'Serge', 'Landry', 'Boris', 'Cédric', 'Yannick', 'Arnaud', 'Hervé', 'Junior', 'Fabrice', 'Loïc'],
        'F' => ['Clarisse', 'Vanessa', 'Mireille', 'Sandrine', 'Larissa', 'Carine', 'Estelle'],
    ];

    public function run(
        LicenceService $licences, PaymentService $payments, SimulatedGateway $gateway,
        EventService $events, CategoryChangeService $changes, DesignationService $designations, EntryService $entries,
    ): void {
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('Données de test : refusées hors du poste de développement.');

            return;
        }

        if (Event::where('title', self::TITLE)->upcoming()->exists()) {
            $this->command?->warn('« '.self::TITLE.' » est déjà présent.');

            return;
        }

        // Une alerte par licence remplirait les notifications des comptes de test.
        Notification::fake();

        DB::transaction(function () use ($licences, $payments, $gateway, $events, $changes, $designations, $entries) {
            [$agent, $president] = [User::where('email', 'agent@judo.test')->firstOrFail(), User::where('email', 'president@judo.test')->firstOrFail()];
            $clubs = Club::where('active', true)->orderBy('name')->take(4)->get();
            $grades = Grade::whereIn('name', ['1er kyu', '1er dan', '2e dan'])->get();
            $weights = collect(self::CATEGORIES)->map(fn (array $row): array => [
                WeightCategory::where(['sex' => $row[0], 'limit_kg' => $row[1], 'is_over' => false])->whereRelation('ageCategory', 'name', 'Seniors')->firstOrFail(), $row[2],
            ]);
            // La pesée ouvre la veille : elle est possible tout de suite, et pendant une semaine.
            $today = CarbonImmutable::parse(Event::today());
            $event = $events->publish($agent, $events->create($agent, [
                'type' => 'competition', 'title' => self::TITLE, 'region_id' => Region::where('code', 'CEN')->firstOrFail()->id, 'city' => 'Yaoundé', 'venue' => 'Palais des sports',
                'starts_on' => $today->addDay()->toDateString(), 'ends_on' => $today->addWeek()->toDateString(), 'entry_deadline' => $today->toDateString(),
                // Toutes les catégories Seniors, pour pouvoir surclasser ou sous-classer.
                'categories' => WeightCategory::whereRelation('ageCategory', 'name', 'Seniors')->pluck('id')->all(),
            ]));
            $changes->configure($president, $event, ['accepted' => true, 'fee' => 10000]);
            $designations->designate($president, $event, ['user_id' => User::where('email', 'staff@judo.test')->firstOrFail()->id, 'role' => 'technical_staff', 'position' => 'Responsable de la pesée']);
            $rows = [];
            $index = 0;

            foreach ($weights as [$weight, $count]) {
                $category = $event->categories()->where(['sex' => $weight->sex, 'limit_kg' => $weight->limit_kg, 'is_over' => false])->firstOrFail();

                foreach (range(0, $count - 1) as $n) {
                    $athlete = Athlete::factory()->create([
                        'last_name' => self::LAST_NAMES[$index % count(self::LAST_NAMES)], 'first_name' => self::FIRST_NAMES[$weight->sex->value][$n],
                        'sex' => $weight->sex, 'birth_date' => $today->subYears(22 + $index % 8)->startOfYear()->addDays($index * 7)->toDateString(),
                        'club_id' => $clubs[$index % $clubs->count()]->id, 'grade_id' => $grades[$index % $grades->count()]->id, 'weight_category_id' => $weight->id,
                    ]);
                    $licence = $licences->request($agent, ['function' => 'athlete', 'athlete_id' => $athlete->id]);
                    $payment = $licences->pay($agent, $licence, ['operator' => $index % 2 ? 'orange' : 'mtn', 'phone' => '670000000']);
                    $payments->handleCallback($gateway->callback($payment, true));
                    $licences->approve($agent, $licence);
                    $rows[] = ['function' => 'athlete', 'athlete_id' => $athlete->id, 'event_category_id' => $category->id];
                    $index++;
                }
            }

            $entered = $entries->enter($agent, $event, ['video_consent' => true, 'entries' => $rows]);
            $entries->approve($agent, $event, $entered->modelKeys());
            $this->command?->info("« {$event->title} » : {$entered->count()} athlètes licenciés à peser.");
        });
    }
}
