<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\LicenceFunction;
use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Fee;
use App\Models\Grade;
use App\Models\Licence;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Events\CategoryChangeService;
use App\Services\Events\DesignationService;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Federation\AnnouncementService;
use App\Services\Federation\LicenceService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Données de test, décrites dans COMPTES-DE-TEST.md (dossier JUDO.CM).
 * Tout remettre à zéro : php artisan migrate:fresh --seed
 */
class DatabaseSeeder extends Seeder
{
    public const PASSWORD = 'judocm2026';

    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);

        if (! app()->environment('local', 'testing')) {
            $this->command?->error('Données fictives refusées hors du poste de développement.');

            return;
        }
        if (User::where('email', 'admin@judo.test')->exists()) {
            $this->command?->warn('Données de test déjà présentes. Pour repartir de zéro : php artisan migrate:fresh --seed');

            return;
        }

        $this->fees();
        $this->clubs();
        $this->accounts();
        $this->athletes();
        $this->licences(app(LicenceService::class), app(PaymentService::class), app(SimulatedGateway::class));

        $this->events(app(EventService::class));
        $this->weighIn(app(EventService::class), app(EntryService::class), app(DesignationService::class));

        app(AnnouncementService::class)->send(User::firstWhere('email', 'agent@judo.test'), [
            'audiences' => ['clubs', 'coaches', 'referees'], 'title' => 'Bienvenue sur Judo.cm',
            'body' => 'Les demandes de licence de la saison sont ouvertes. Pensez à ajouter la photo de chaque athlète.',
        ]);
    }

    /** Montants d'exemple des maquettes. */
    private function fees(): void
    {
        $amounts = [
            'athlete_licence' => 5000, 'youth_licence' => 3000, 'coach_licence' => 10000,
            'referee_licence' => 10000, 'club_affiliation' => 50000, 'competition_entry' => 5000,
        ];
        foreach ($amounts as $type => $amount) {
            Fee::where(['type' => $type, 'amount' => 0, 'active' => false])->update(['amount' => $amount, 'active' => true]);
        }
    }

    private function clubs(): void
    {
        $clubs = [
            ['Club A', 'Douala', 'LIT'], ['Club B', 'Yaoundé', 'CEN'], ['Club C', 'Bafoussam', 'OUE'],
            ['Club D', 'Garoua', 'NOR'], ['Club E', 'Bertoua', 'EST'],
        ];
        foreach ($clubs as [$name, $city, $region]) {
            Club::create(['name' => $name, 'city' => $city, 'region_id' => Region::firstWhere('code', $region)->id, 'dojo' => "Dojo de $city", 'tatami_count' => 2]);
        }
        Club::firstWhere('name', 'Club E')->forceFill(['active' => false])->save();
    }

    private function accounts(): void
    {
        // [adresse, prénom, nom, rôle, club, téléphone]
        $accounts = [
            ['admin', 'Alice', 'Admin', Role::Administrator, null, '+237690000001'],
            ['president', 'Paul', 'Président', Role::President, null, '+237690000002'],
            ['agent', 'Agnès', 'Agent', Role::FederationAgent, null, '+237690000003'],
            ['club-a', 'Albert', 'Club A', Role::ClubManager, 'Club A', '+237690000004'],
            ['club-b', 'Béa', 'Club B', Role::ClubManager, 'Club B', '+237690000005'],
            ['coach', 'Carl', 'Coach', Role::Coach, 'Club A', '+237690000006'],
            ['arbitre', 'Ariane', 'Arbitre', Role::Referee, null, '+237690000007'],
            ['staff', 'Steve', 'Staff', Role::TechnicalStaff, null, '+237690000008'],
            ['expert', 'Emma', 'Expert', Role::Expert, null, '+237690000009'],
            ['athlete', 'Théo', 'Athlète', Role::Athlete, null, '+237690000010'],
            ['client', 'Clara', 'Client', Role::Buyer, null, '+237690000011'],
            ['desactive', 'Denis', 'Désactivé', Role::Referee, null, '+237690000012'],
        ];
        foreach ($accounts as [$login, $first, $last, $role, $club, $phone]) {
            User::factory()->role($role, $club ? Club::firstWhere('name', $club)->id : null)->create([
                'email' => "$login@judo.test", 'first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'password' => self::PASSWORD,
            ]);
        }
        User::firstWhere('email', 'desactive@judo.test')->forceFill(['status' => AccountStatus::Disabled])->save();
    }

    private function athletes(): void
    {
        $minor = today()->subYears(16)->toDateString();
        // [prénom, nom, club, naissance, sexe, limite de poids, grade]
        $athletes = [
            ['Aline', 'Validée', 'Club A', '2001-04-12', 'F', 57, '1er dan'], ['Luc', 'Apayer', 'Club A', '2003-09-02', 'M', 73, '1er kyu'],
            ['Marc', 'Échec', 'Club A', '2000-02-20', 'M', 81, '1er dan'], ['Rose', 'Refusée', 'Club A', '1999-11-05', 'F', 63, '1er dan'],
            ['Nina', 'Nouvelle', 'Club A', '2004-07-15', 'F', 52, '2e kyu'], ['Max', 'Mineur', 'Club A', $minor, 'M', 66, '1er kyu'],
            ['Bruno', 'Avalider', 'Club B', '1999-01-25', 'M', 73, '1er dan'], ['Bella', 'Bravo', 'Club B', '2002-03-08', 'F', 48, '1er dan'],
            ['Chris', 'Charlie', 'Club C', '2000-06-18', 'M', 90, '2e dan'], ['David', 'Delta', 'Club D', '1998-12-01', 'M', 100, '2e dan'],
        ];
        foreach ($athletes as [$first, $last, $club, $birth, $sex, $limit, $grade]) {
            Athlete::factory()->create([
                'last_name' => $last, 'first_name' => $first, 'birth_date' => $birth, 'sex' => $sex,
                'club_id' => Club::firstWhere('name', $club)->id,
                'grade_id' => Grade::firstWhere('name', $grade)->id,
                'weight_category_id' => WeightCategory::firstWhere(['sex' => $sex, 'limit_kg' => $limit, 'is_over' => false])->id,
                'guardian_name' => $birth === $minor ? 'Parent de Max' : null,
                'guardian_consented_at' => $birth === $minor ? now() : null,
            ]);
        }
    }

    /** Une compétition ouverte aux engagements, et une réunion encore en brouillon. */
    private function events(EventService $events): void
    {
        $agent = User::firstWhere('email', 'agent@judo.test');
        $day = fn (int $days): string => today()->addDays($days)->toDateString();
        $place = ['region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé'];
        $events->publish($agent, $events->create($agent, [
            ...$place, 'type' => 'competition', 'title' => 'Championnat national Seniors', 'venue' => 'Palais des sports',
            'starts_on' => $day(60), 'ends_on' => $day(61), 'entry_deadline' => $day(45), 'entry_fee' => 5000, 'categories' => WeightCategory::pluck('id')->all(),
        ]));
        $dan = Grade::firstWhere('name', '1er kyu')->id;
        $events->publish($agent, $events->create($agent, [...$place, 'type' => 'dan_exam', 'title' => 'Passage de DAN', 'starts_on' => $day(40), 'ends_on' => $day(40), 'entry_deadline' => $day(30), 'min_grade_id' => $dan, 'entry_fee' => 15000]));
        $events->publish($agent, $events->create($agent, [...$place, 'type' => 'seminar', 'title' => 'Séminaire technique', 'starts_on' => $day(50), 'ends_on' => $day(51), 'entry_deadline' => $day(40)]));
        $events->create($agent, [...$place, 'type' => 'meeting', 'title' => 'Assemblée générale', 'starts_on' => $day(90), 'ends_on' => $day(90)]);
    }

    /** Une compétition qui commence demain : le staff désigné peut peser deux athlètes. */
    private function weighIn(EventService $events, EntryService $entries, DesignationService $designations): void
    {
        [$president, $agent] = [User::firstWhere('email', 'president@judo.test'), User::firstWhere('email', 'agent@judo.test')];
        // Le jour de Douala : entre minuit et une heure, today() est encore la veille.
        $today = Event::today();
        $tomorrow = CarbonImmutable::parse($today)->addDay()->toDateString();
        $event = $events->publish($agent, $events->create($agent, [
            'type' => 'competition', 'title' => 'Open de Douala', 'region_id' => Region::firstWhere('code', 'LIT')->id, 'city' => 'Douala',
            'starts_on' => $tomorrow, 'ends_on' => $tomorrow, 'entry_deadline' => $today, 'categories' => WeightCategory::pluck('id')->all(),
        ]));
        app(CategoryChangeService::class)->configure($president, $event, ['accepted' => true, 'fee' => 10000]);
        foreach (['staff' => ['technical_staff', 'Responsable de la pesée'], 'arbitre' => ['referee', 'National']] as $login => [$role, $position]) {
            $designations->designate($president, $event, ['user_id' => User::firstWhere('email', "$login@judo.test")->id, 'role' => $role, 'position' => $position]);
        }
        // Le dernier jour de la saison, les licences ne couvrent pas demain : la liste reste vide.
        $entered = Athlete::with('weightCategory')->whereIn('last_name', ['Validée', 'Bravo'])
            ->whereHas('licences', fn ($query) => $query->where('status', LicenceStatus::Validated)
                ->whereHas('season', fn ($season) => $season->whereDate('starts_on', '<=', $tomorrow)->whereDate('ends_on', '>=', $tomorrow)))->get()
            ->map(fn (Athlete $athlete): Entry => $entries->enter(User::firstWhere('email', $athlete->last_name === 'Bravo' ? 'club-b@judo.test' : 'club-a@judo.test'), $event, [
                'video_consent' => true, 'entries' => [[
                    'function' => 'athlete', 'athlete_id' => $athlete->id,
                    'event_category_id' => $event->categories->first(fn ($category) => $category->sex === $athlete->sex && $category->limit_kg === $athlete->weightCategory->limit_kg && ! $category->is_over)->id,
                ]],
            ])->sole());
        if ($entered->isNotEmpty()) {
            $entries->approve($agent, $event, $entered->pluck('id')->all());
        }
    }

    /** Une licence dans chaque état ; Nina, Max et David n'en ont pas cette saison. */
    private function licences(LicenceService $licences, PaymentService $payments, SimulatedGateway $gateway): void
    {
        $agent = User::firstWhere('email', 'agent@judo.test');
        $managers = ['Club A' => User::firstWhere('email', 'club-a@judo.test'), 'Club B' => User::firstWhere('email', 'club-b@judo.test')];
        $athlete = function (string $lastName) use ($licences, $agent, $managers): Licence {
            $athlete = Athlete::with('club')->firstWhere('last_name', $lastName);

            return $licences->request($managers[$athlete->club->name] ?? $agent, ['function' => 'athlete', 'athlete_id' => $athlete->id]);
        };
        $staff = fn (string $function): Licence => $licences->request($managers['Club A'], [
            'function' => $function, 'club_id' => Club::firstWhere('name', 'Club A')->id, 'email' => ($function === 'coach' ? 'coach' : 'arbitre').'@judo.test',
        ]);
        $pay = function (Licence $licence, bool $succeeded = true, string $operator = 'mtn') use ($licences, $payments, $gateway, $agent, $managers): Licence {
            $payment = $licences->pay($managers[$licence->club->name] ?? $agent, $licence, ['operator' => $operator, 'phone' => '670000000']);
            $payments->handleCallback($gateway->callback($payment, $succeeded));

            return $licence;
        };

        $licences->approve($agent, $pay($athlete('Validée')));
        $licences->approve($agent, $pay($athlete('Bravo'), operator: 'orange'));
        $licences->approve($agent, $pay($athlete('Charlie')));
        $licences->approve($agent, $pay($staff('coach'), operator: 'orange'));
        $licences->refuse($agent, $pay($athlete('Refusée')), 'Photo absente : ajoutez-la puis représentez la demande.');
        $pay($athlete('Avalider'));
        $pay($staff('referee'));
        $pay($athlete('Échec'), succeeded: false);
        $athlete('Apayer');

        // Une licence de la saison passée, donc expirée.
        $current = Season::orderByDesc('starts_on')->firstOrFail();
        $start = $current->starts_on->subYear();
        $past = Season::create(['name' => $start->year.'-'.$current->starts_on->year, 'starts_on' => $start, 'ends_on' => $current->starts_on->subDay()]);
        $old = Athlete::firstWhere('last_name', 'Delta');
        (new Licence)->forceFill([
            'number' => 'CMR-'.$start->format('y').'-00001', 'season_id' => $past->id, 'club_id' => $old->club_id, 'athlete_id' => $old->id,
            'function' => LicenceFunction::Athlete, 'amount' => 5000, 'status' => LicenceStatus::Validated, 'validated_at' => $start->addMonth(),
        ])->save();
    }
}
