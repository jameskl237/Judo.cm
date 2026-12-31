<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\ReferenceList;
use App\Enums\Role;
use App\Enums\Sex;
use App\Livewire\Competition\Rankings;
use App\Livewire\Events\EventForm;
use App\Livewire\Federation\Settings;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\CompetitionLevel;
use App\Models\Contest;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\DrawService;
use App\Services\Competition\ProgressService;
use App\Services\Competition\RankingService;
use App\Services\Events\EventService;
use App\Services\Federation\SettingsService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Classement national (ATH-05), son barème (ATH-06), et les clubs et régions par médailles (ATH-07). */
class RankingTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $admin;

    private WeightCategory $weight;

    private RankingService $ranking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-03-01 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->admin = User::factory()->role(Role::Administrator)->create();
        $this->weight = WeightCategory::where(['sex' => 'M', 'limit_kg' => 73, 'is_over' => false])->sole();
        $this->ranking = app(RankingService::class);
    }

    private function level(string $name): CompetitionLevel
    {
        return CompetitionLevel::firstWhere('name', $name);
    }

    private function competition(?string $level, string $day = '2027-03-01'): Event
    {
        $events = app(EventService::class);

        return $events->publish($this->agent, $events->create($this->agent, [
            'type' => 'competition', 'title' => 'Compétition du '.$day, 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => $day, 'ends_on' => $day, 'entry_deadline' => $day, 'categories' => [$this->weight->id], 'competition_level_id' => $level ? $this->level($level)->id : null,
        ]));
    }

    /** @return list<Athlete> */
    private function athletes(int $count): array
    {
        return array_map(fn (): Athlete => Athlete::factory()->for(Club::factory())->create(['sex' => 'M', 'birth_date' => '2000-01-01']), range(1, $count));
    }

    /** Joue toute la catégorie : le premier de la liste gagne toujours. @param list<Athlete> $athletes */
    private function play(Event $event, array $athletes, bool $finish = true): void
    {
        $category = $event->categories()->sole();
        $order = [];

        foreach ($athletes as $index => $athlete) {
            $entry = (new Entry)->forceFill([
                'event_id' => $event->id, 'event_category_id' => $category->id, 'club_id' => $athlete->club_id, 'athlete_id' => $athlete->id,
                'function' => 'athlete', 'status' => EntryStatus::Validated, 'video_consented_at' => now(),
            ]);
            $entry->save();
            $order[$entry->id] = $index;
            (new WeighIn)->forceFill(['entry_id' => $entry->id, 'event_category_id' => $category->id, 'weighed_by_id' => $this->agent->id, 'weight_kg' => 72, 'decision' => 'compliant'])->save();
        }

        $draws = app(DrawService::class);
        $draw = $draws->publish($this->agent, $draws->generate($this->agent, $event, $category->id));

        while ($contest = Contest::where(['draw_id' => $draw->id, 'state' => 'pending'])->whereNotNull('white_entry_id')->whereNotNull('blue_entry_id')->orderBy('number')->first()) {
            $winner = $order[$contest->white_entry_id] < $order[$contest->blue_entry_id] ? $contest->white_entry_id : $contest->blue_entry_id;
            $contest->forceFill(['state' => 'finished', 'winner_entry_id' => $winner, 'win_reason' => 'ippon', 'called_at' => now(), 'finished_at' => now()])->save();
            app(ProgressService::class)->advance($draw->id);

            if (! $finish) {
                return;
            }
        }
    }

    /** @return array<string, array{int, int}> athlète => rang et points */
    private function scores(): array
    {
        return $this->ranking->table($this->weight->id)->mapWithKeys(fn (array $row): array => [$row['athlete']->id => [$row['rank'], $row['points']]])->all();
    }

    public function test_points_add_up_by_level_and_place(): void
    {
        [$a, $b, $c, $d] = $this->athletes(4);
        $this->play($this->competition('Championnat national'), [$a, $b, $c, $d]);
        // Une poule de quatre donne deux troisièmes, à égalité.
        $this->assertSame([$a->id => [1, 100], $b->id => [2, 70]], array_slice($this->scores(), 0, 2));
        $this->assertSame([[3, 50], [3, 50]], [$this->scores()[$c->id], $this->scores()[$d->id]]);

        $this->travelTo('2027-04-10 12:00');
        $this->play($this->competition('Compétition régionale', '2027-04-10'), [$b, $a]);
        $this->assertSame([[1, 135], [2, 120]], [$this->scores()[$a->id], $this->scores()[$b->id]]);
        // Sans niveau, aucun point.
        $this->play($this->competition(null, '2027-04-10'), [$d, $c]);
        $this->assertSame([3, 50], $this->scores()[$d->id]);

        $this->get('/classement')->assertOk()->assertSeeInOrder([$a->full_name, $b->full_name])->assertSee('+100')->assertSee('135');
        $this->get("/judokas/{$b->id}")->assertOk()->assertSee('N° 2')->assertSee('120 points');
        $this->getJson("/api/v1/rankings?categorie={$this->weight->id}")->assertOk()->assertJsonPath('data.athletes.0.points', 135)->assertJsonPath('data.athletes.0.athlete.id', $a->id)->assertJsonPath('data.athletes.0.medals', ['gold' => 1, 'silver' => 1, 'bronze' => 0]);
        $this->getJson('/api/v1/rankings?categorie=inconnue')->assertNotFound();
    }

    public function test_the_national_ranking_adds_up_every_category_and_filters_women_and_men(): void
    {
        $men = $this->weight;
        $women = WeightCategory::where(['sex' => 'F', 'age_category_id' => $men->age_category_id, 'is_over' => false])->firstOrFail();
        $heavier = WeightCategory::where(['sex' => 'M', 'age_category_id' => $men->age_category_id, 'limit_kg' => 81, 'is_over' => false])->sole();
        [$a, $b, $c] = $this->athletes(3);
        [$d, $e] = $this->athletes(2);
        foreach ([$d, $e] as $woman) {
            $woman->forceFill(['sex' => 'F'])->save();
        }
        foreach (['Abanda' => $a, 'Bessala' => $b, 'Chedjou' => $c, 'Djoumessi' => $d, 'Ekambi' => $e] as $name => $athlete) {
            $athlete->update(['last_name' => $name, 'first_name' => 'Judoka']);
        }

        $this->play($this->competition('Championnat national'), [$a, $b]);
        $this->weight = $heavier;
        $this->play($this->competition('Compétition régionale'), [$b, $c]);
        $this->weight = $women;
        $this->play($this->competition('Championnat national'), [$d, $e]);
        $scores = fn (?Sex $sex = null): array => $this->ranking->national($sex)->mapWithKeys(fn (array $row): array => [$row['athlete']->id => [$row['rank'], $row['points']]])->all();

        // Deuxième en −73 kg puis premier en −81 kg : ses points s'additionnent et il passe devant.
        $general = $scores();
        $this->assertSame([1, 120], $general[$b->id]);
        $this->assertSame([[2, 100], [2, 100]], [$general[$a->id], $general[$d->id]]);
        $this->assertSame([[4, 70], [5, 35]], [$general[$e->id], $general[$c->id]]);
        $this->assertSame([$d->id => [1, 100], $e->id => [2, 70]], $scores(Sex::Female));
        $this->assertSame([$b->id => [1, 120], $a->id => [2, 100], $c->id => [3, 35]], $scores(Sex::Male));

        $this->get('/classement')->assertOk()->assertSee('toutes catégories confondues')->assertSee($b->full_name)->assertSee($d->full_name)->assertSee($heavier->label);
        Livewire::test(Rankings::class)->call('filter', 'F')->assertSee('Classement national des dames')->assertSeeInOrder([$d->full_name, $e->full_name])->assertDontSee($b->full_name)
            ->call('filter', 'M')->assertSee('Classement national des hommes')->assertSeeInOrder([$b->full_name, $a->full_name, $c->full_name])->assertDontSee($d->full_name)
            ->set('category', $heavier->id)->assertSee($c->full_name)->assertDontSee($a->full_name)
            ->call('filter', 'F')->assertSet('category', '');
        // Une catégorie d'hommes ne s'ouvre pas chez les dames, et un sexe inconnu montre tout le monde.
        $this->get("/classement?sexe=F&categorie={$men->id}")->assertOk()->assertSee($d->full_name)->assertDontSee($a->full_name);
        $this->get('/classement?sexe=X')->assertOk()->assertSee($a->full_name)->assertSee($d->full_name);

        $this->getJson('/api/v1/rankings?categorie=toutes')->assertOk()->assertJsonCount(5, 'data.athletes')->assertJsonPath('data.athletes.0.athlete.id', $b->id);
        $this->getJson('/api/v1/rankings?categorie=toutes&sexe=F')->assertOk()->assertJsonCount(2, 'data.athletes')->assertJsonPath('data.athletes.0.athlete.id', $d->id);
        $this->getJson('/api/v1/rankings?categorie=toutes&sexe=X')->assertUnprocessable();
    }

    public function test_every_account_reads_the_ranking_in_its_space_and_prints_it_with_the_letterhead(): void
    {
        [$a, $b] = $this->athletes(2);
        $this->play($this->competition('Championnat national'), [$a, $b]);

        // Un visiteur lit le classement, sans le menu ni l'impression.
        $this->get('/classement')->assertOk()->assertDontSee('/classement/impression');
        $this->get('/classement/impression')->assertRedirect(route('login'));

        foreach (Role::cases() as $role) {
            $this->actingAs(User::factory()->role($role)->create());
            $this->get('/classement')->assertOk()->assertSee('Mon compte,')->assertSee('/classement/impression');
            $this->get('/menu')->assertOk()->assertSee(route('rankings'));
            $this->get('/classement/impression')->assertOk()->assertSee(config('federation.name'))->assertSeeInOrder([$a->full_name, $b->full_name])->assertSee('Page 1/1');
        }

        $this->get("/classement/impression?categorie={$this->weight->id}")->assertOk()->assertSee($this->weight->label)->assertSee($a->full_name);
        $this->get('/classement/impression?vue=clubs&saison=toutes')->assertOk()->assertSee('Classement des clubs')->assertSee($a->club->name);
        $this->get('/classement/impression?vue=regions')->assertOk()->assertSee($a->club->region->name);
        // Une liste vide ou une catégorie inconnue ne s'imprime pas.
        $this->get('/classement/impression?sexe=F')->assertNotFound();
        $this->get('/classement/impression?categorie=inconnue')->assertNotFound();
        $this->get('/classement?sexe=F')->assertOk()->assertDontSee('/classement/impression');
    }

    public function test_clubs_and_regions_are_ranked_by_medals_over_a_season(): void
    {
        [$a, $b, $c, $d, $e] = $this->athletes(5);
        $a->club->update(['name' => 'Club Or', 'region_id' => Region::firstWhere('code', 'LIT')->id]);
        $b->club->update(['name' => 'Club Argent', 'region_id' => Region::firstWhere('code', 'CEN')->id]);
        foreach ([$c, $d, $e] as $other) {
            $other->club->update(['region_id' => Region::firstWhere('code', 'CEN')->id]);
        }
        // Sans niveau, une compétition ne donne pas de points, mais ses médailles comptent.
        $this->play($this->competition(null), [$a, $b, $c, $d, $e]);
        // Transféré ensuite : la médaille reste au club de l'époque.
        $a->forceFill(['club_id' => $e->club_id])->save();
        $medals = fn (string $query): array => $this->getJson("/api/v1/rankings/medals?$query")->assertOk()->json('data.delegations');

        $this->assertSame(['rank' => 1, 'name' => 'Club Or', 'gold' => 1, 'silver' => 0, 'bronze' => 0], $medals('par=clubs')[0]);
        // Le cinquième n'a pas de médaille ; les deux troisièmes sont à égalité.
        $this->assertSame([1, 2, 3, 3], array_column($medals('par=clubs'), 'rank'));
        $this->assertSame([['Littoral', 1, 0, 0], ['Centre', 0, 1, 2]], array_map(fn (array $row): array => [$row['name'], $row['gold'], $row['silver'], $row['bronze']], $medals('par=regions')));
        $this->get('/classement?vue=clubs')->assertOk()->assertSeeInOrder(['Club Or', 'Club Argent']);
        $this->get('/classement?vue=regions')->assertOk()->assertSeeInOrder(['Littoral', 'Centre']);
        $this->get('/classement?vue=inconnue')->assertOk()->assertSee('Classement national');

        // Une autre saison repart de zéro.
        $old = Season::sole();
        $this->travelTo('2027-10-01 12:00');
        Season::create(['name' => '2027-2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-08-31']);
        $this->assertSame([], $medals('par=clubs'));
        $this->assertCount(4, $medals("par=clubs&saison={$old->id}"));
        $this->assertCount(4, $medals('par=clubs&saison=toutes'));
        $this->get('/classement?vue=clubs')->assertOk()->assertSee('Aucune médaille pour cette saison');
        Livewire::test(Rankings::class)->call('show', 'clubs')->set('season', Rankings::ALL)->assertSee('Club Or');
        $this->getJson('/api/v1/rankings/medals?par=autre')->assertUnprocessable();
        $this->getJson('/api/v1/rankings/medals?par=clubs&saison=x')->assertNotFound();
    }

    public function test_points_expire_after_their_validity(): void
    {
        [$a, $b] = $this->athletes(2);
        $this->play($this->competition('Championnat national'), [$a, $b]);
        $this->travelTo('2028-03-01 12:00');
        $this->assertCount(2, $this->scores());
        $this->travelTo('2028-03-02 12:00');
        $this->assertSame([], $this->scores());
    }

    public function test_unfinished_cancelled_or_uncontested_categories_give_nothing(): void
    {
        [$a, $b, $c] = $this->athletes(3);
        $running = $this->competition('Championnat national');
        $this->play($running, [$a, $b, $c], finish: false);
        $this->assertSame([], $this->scores());
        $this->play($this->competition('Championnat national'), [$a]);
        $this->assertSame([], $this->scores());
        $cancelled = $this->competition('Championnat national');
        $this->play($cancelled, [$a, $b]);
        $this->assertCount(2, $this->scores());
        app(EventService::class)->cancel($this->agent, $cancelled, 'Motif');
        $this->assertSame([], $this->scores());
        $this->get('/classement')->assertOk()->assertSee('Aucun athlète n’a encore de points');
    }

    public function test_the_administrator_changes_the_points_and_the_ranking_follows(): void
    {
        [$a, $b] = $this->athletes(2);
        $this->play($this->competition('Championnat national'), [$a, $b]);

        Livewire::actingAs($this->admin)->test(Settings::class, ['section' => 'points-classement'])->assertSee('Points du classement')->assertSet('rows.0.points_1', 100)
            ->set('rows.0.points_1', 200)->set('rows.0.points_2', 120)->call('saveRows')->assertHasNoErrors()
            ->call('addRow')->set('rows.3', ['id' => null, 'name' => 'Coupe du Cameroun', 'points_1' => 80, 'points_2' => 60, 'points_3' => 40, 'points_5' => 20, 'points_7' => 10, 'valid_months' => 24, 'active' => true])->call('saveRows')->assertHasNoErrors()
            ->set('rows.0.points_3', 150)->call('saveRows')->assertHasErrors('rows.0.points_3')->assertSee('Une moins bonne place ne peut pas donner plus de points.');

        $this->assertSame([[1, 200], [2, 120]], array_values($this->scores()));
        $this->assertSame(24, $this->level('Coupe du Cameroun')->valid_months);
        $this->assertSame(2, AuditLog::where('action', 'parametres.modification')->count());
        $president = User::factory()->role(Role::President)->create();
        $this->assertThrows(fn () => app(SettingsService::class)->saveEntries($president, ReferenceList::CompetitionLevels, []), AuthorizationException::class);
    }

    public function test_the_administrator_corrects_the_level_of_a_finished_competition(): void
    {
        [$a, $b] = $this->athletes(2);
        $event = $this->competition(null);
        $this->play($event, [$a, $b]);
        $this->travelTo('2027-03-10 12:00');
        $this->assertSame([], $this->scores());
        $level = $this->level('Autre tournoi');

        Livewire::actingAs($this->admin)->test(Settings::class, ['section' => 'points-classement'])->assertSee($event->title)
            ->set("levels.{$event->id}", $level->id)->call('saveLevels')->assertHasNoErrors();
        $this->assertSame([[1, 30], [2, 21]], array_values($this->scores()));
        $this->assertSame(['avant' => null, 'apres' => 'Autre tournoi'], AuditLog::where('action', 'evenement.niveau')->sole()->details);
        $this->assertThrows(fn () => $this->ranking->assignLevels($this->agent, [$event->id => null]), AuthorizationException::class);

        $other = $this->level('Championnat national');
        $other->update(['active' => false]);
        $this->assertThrows(fn () => $this->ranking->assignLevels($this->admin, [$event->id => $other->id]), ValidationException::class);
        $this->ranking->assignLevels($this->admin, [$event->id => '']);
        $this->assertSame([], $this->scores());
    }

    public function test_the_level_is_chosen_in_the_competition_form_only(): void
    {
        $level = $this->level('Championnat national');
        $form = ['title' => 'Coupe', 'region_id' => Region::first()->id, 'city' => 'Douala', 'starts_on' => '2027-05-01', 'ends_on' => '2027-05-01', 'entry_deadline' => '2027-04-20', 'categories' => [$this->weight->id], 'competition_level_id' => $level->id];
        Livewire::actingAs($this->agent)->test(EventForm::class)->assertSee('100 points au premier')->set($form)->call('submit')->assertHasNoErrors();
        $event = Event::sole();
        $this->assertSame($level->id, $event->competition_level_id);
        Livewire::actingAs($this->agent)->test(EventForm::class, ['event' => $event])->assertSet('competition_level_id', $level->id);
        $this->assertNull(app(EventService::class)->update($this->agent, $event, ['type' => 'seminar'])->competition_level_id);
    }
}
