<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Events\ResultsPublished;
use App\Livewire\Competition\Contests;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Contest;
use App\Models\ContestAction;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Region;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Competition\ResultsService;
use App\Services\Competition\ResultsSheet;
use App\Services\Competition\ScheduleService;
use App\Services\Competition\SpotlightService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event as Events;
use Livewire\Livewire;
use Tests\TestCase;

/** Résultats en direct et podiums (CMP-20). */
class ResultsTest extends TestCase
{
    use RefreshDatabase;

    private DrawService $draws;

    private DeskService $desk;

    private CallService $calls;

    private ScheduleService $schedule;

    private User $agent;

    private User $staff;

    private Event $event;

    /** @var Collection<int, Club> */
    private Collection $clubs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-03-01 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->calls = app(CallService::class);
        [$this->draws, $this->schedule, $this->desk] = [app(DrawService::class), app(ScheduleService::class), app(DeskService::class)];
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create();
        $this->clubs = Club::factory()->count(4)->create();
        $events = app(EventService::class);
        $this->event = $events->publish($this->agent, $events->create($this->agent, [
            'type' => 'competition', 'title' => 'Championnat national', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-15', 'entry_deadline' => '2027-03-05',
            'categories' => WeightCategory::where('sex', 'M')->whereIn('limit_kg', [73, 81, 90])->whereRelation('ageCategory', 'name', 'Seniors')->pluck('id')->all(),
        ]));
        $this->staff->roleAssignments()->create(['role' => 'technical_staff', 'scope_type' => 'event', 'scope_id' => $this->event->id]);
        $this->travelTo('2027-03-13 09:00');
    }

    private function category(int $limit): string
    {
        return $this->event->categories()->where(['limit_kg' => $limit, 'is_over' => false])->sole()->id;
    }

    private function draw(int $limit, int $count): Draw
    {
        foreach (range(1, $count) as $n) {
            $club = $this->clubs[$n % 4];
            $entry = (new Entry)->forceFill([
                'event_id' => $this->event->id, 'event_category_id' => $this->category($limit), 'club_id' => $club->id, 'function' => 'athlete', 'video_consented_at' => now(), 'status' => EntryStatus::Validated,
                'athlete_id' => Athlete::factory()->create(['club_id' => $club->id, 'sex' => 'M', 'last_name' => "Judoka$limit", 'first_name' => 'N'.Athlete::count()])->id,
            ]);
            $entry->save();
            (new WeighIn)->forceFill(['entry_id' => $entry->id, 'event_category_id' => $entry->event_category_id, 'weighed_by_id' => $this->agent->id, 'weight_kg' => $limit - 1, 'decision' => 'compliant'])->save();
        }
        $draw = $this->draws->generate($this->agent, $this->event, $this->category($limit));

        return $this->draws->publish($this->agent, $draw);
    }

    /** Le jour J, à 9 h à Douala. */
    private function start(): void
    {
        $this->schedule->plan($this->staff, $this->event);
        $this->event->refresh();
        $this->travelTo('2027-03-14 08:00');
    }

    private function next(int $tatami = 1): Contest
    {
        return $this->schedule->contests($this->event)->where('tatami', $tatami)->whereNull('called_at')->orderBy('running_order')->firstOrFail();
    }

    private function contest(int $number, int $limit = 73): Contest
    {
        return $this->schedule->contests($this->event)->where('number', $number)->whereRelation('draw', 'event_category_id', $this->category($limit))->sole();
    }

    /** @return array<string, mixed> */
    private function act(Contest $contest, string $action, float $after = 0): array
    {
        $this->travel((int) ($after * 1000))->milliseconds();
        [$type, $side] = [...explode(' ', $action), null];

        return $this->desk->act($this->staff, $contest, ['type' => $type, 'side' => $side], 'cle-'.ContestAction::count());
    }

    /** Appelle le prochain combat du tatami 1, le termine et le valide. @param list<string> $actions après hajime */
    private function play(array $actions): Contest
    {
        $contest = $this->next();
        $this->calls->call($this->staff, $contest);
        $this->act($contest->refresh(), 'hajime');
        foreach ($actions as $action) {
            $state = $this->act($contest, $action, 5);
        }
        $this->desk->confirm($this->staff, $contest, $state['sequence']);

        return $contest->refresh();
    }

    /** Joue tous les combats restants : le blanc gagne. */
    private function finish(): void
    {
        while ($this->schedule->contests($this->event)->whereNull('called_at')->exists()) {
            $this->play(['ippon white']);
        }
    }

    /** @return array<string, mixed> */
    private function category73(): array
    {
        return collect($this->getJson("/api/v1/competitions/{$this->event->id}/results")->assertOk()->json('data.categories'))->firstWhere('id', $this->category(73));
    }

    public function test_the_visitor_sees_the_contest_being_fought_then_the_last_result(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 4);
        // Avant le jour : la compétition est annoncée, sans combat.
        $this->get('/')->assertSee('Aucun combat en ce moment')->assertSee('Championnat national');
        $this->get('/direct')->assertSee('Aucune compétition aujourd’hui')->assertSee('Prochaines compétitions');

        $this->start();
        $this->get('/direct')->assertOk()->assertSee('Aucun combat appelé pour l’instant');
        $contest = $this->play(['ippon white']);
        $this->get('/')->assertSee('Dernier résultat')->assertSee('Vainqueur : '.$contest->white->person_name);

        $called = $this->next();
        $this->calls->call($this->staff, $called);
        $featured = app(SpotlightService::class)->contest();
        $this->assertSame([$called->id, true], [$featured['contest']->id, $featured['live']]);
        $this->get('/')->assertSee($called->refresh()->blue->person_name)->assertDontSee('Vainqueur : ');
        $this->get('/direct')->assertSee($called->blue->person_name)->assertSee(route('calendar.results', $this->event));

        // Le lendemain de la fin, un combat resté ouvert n'est plus « en direct ».
        $this->travelTo('2027-03-17 09:00');
        $this->assertFalse(app(SpotlightService::class)->contest()['live']);
        $this->get('/direct')->assertSee('Derniers résultats')->assertSee('Championnat national');
    }

    public function test_the_podium_appears_place_by_place(): void
    {
        Events::fake([ResultsPublished::class]);
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $manager = User::factory()->role(Role::ClubManager)->create();
        $manager->roleAssignments()->update(['scope_type' => 'club', 'scope_id' => $this->clubs[0]->id]);
        $page = "/calendrier/{$this->event->id}/resultats";
        $this->get($page)->assertOk()->assertSee('Aucun combat n’a encore été appelé')->assertDontSee('Podiums');
        $this->start();

        foreach (range(1, 6) as $n) {
            $this->play(['ippon white']);
        }
        // Les battus des repêchages sont septièmes ; les médailles attendent les derniers combats.
        $row = $this->category73();
        $this->assertSame([[7, 7], false, 6, 11], [array_column($row['places'], 'place'), $row['complete'], $row['contests_done'], $row['contests_total']]);
        $this->get($page)->assertSee('Combats terminés : 6 sur 11')->assertDontSee('Médaille d’or');
        $this->assertSame(0, $manager->notifications()->count());
        Events::assertNotDispatched(ResultsPublished::class);

        $this->finish();
        $row = $this->category73();
        $this->assertTrue($row['complete']);
        $this->assertSame([1, 2, 3, 3, 5, 5, 7, 7], array_column($row['places'], 'place'));
        $this->assertCount(8, array_unique(array_column($row['places'], 'entry_id')));
        $final = $this->contest(11);
        $this->assertSame([$final->white_entry_id, $final->blue_entry_id], [$row['places'][0]['entry_id'], $row['places'][1]['entry_id']]);
        foreach ([9, 10] as $number) {
            $this->assertContains($this->contest($number)->winner_entry_id, [$row['places'][2]['entry_id'], $row['places'][3]['entry_id']]);
        }
        $this->get($page)->assertSee('Médaille d’or')->assertSee('Derniers résultats')->assertSee($final->white->person_name)->assertDontSee('Combats terminés');
        Events::assertDispatchedTimes(ResultsPublished::class, 1);
        Events::assertDispatched(ResultsPublished::class, fn (ResultsPublished $event): bool => array_column($event->broadcastWith()['podium'], 'place') === [1, 2, 3, 3] && $event->broadcastOn()->name === "competition.{$this->event->id}");
        $medals = array_slice($row['places'], 0, 4);
        $expected = in_array($this->clubs[0]->id, array_column(array_column($medals, 'club'), 'id'), true) ? 1 : 0;
        $this->assertSame($expected, $manager->notifications()->count());
    }

    public function test_the_results_enter_the_athlete_history_by_themselves(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $alone = $this->draw(81, 1)->contests->first()->white->athlete;
        // Un tirage publié avant le jour J ne donne encore aucun titre.
        $this->get("/judokas/{$alone->id}")->assertOk()->assertSee('Aucun résultat enregistré');
        $this->start();
        $first = $this->play(['ippon white']);
        $results = fn (Athlete $athlete): array => $this->getJson("/api/v1/athletes/{$athlete->id}/results")->assertOk()->json('data');
        $line = $results($first->white->athlete)['competitions'][0];
        $this->assertSame([null, false], [$line['place'], $line['complete']]);
        $this->get("/judokas/{$first->white->athlete_id}")->assertSee('En cours')->assertSee('Victoire · ippon')->assertSee($first->blue->person_name);
        $this->get("/judokas/{$first->blue->athlete_id}")->assertSee('Défaite · ippon');
        $this->finish();

        // La fiche dit la même chose que le podium, pour chaque athlète.
        foreach ($this->category73()['places'] as $row) {
            $this->assertSame($row['place'], $results(Athlete::find($row['athlete']['id']))['competitions'][0]['place']);
        }
        $this->assertSame([1, []], [$results($alone)['competitions'][0]['place'], $results($alone)['contests']]);

        // Un athlète transféré garde le club de sa médaille ; une finale corrigée corrige les deux fiches.
        $final = $this->contest(11);
        [$white, $blue] = [$final->white->athlete, $final->blue->athlete];
        $club = $final->white->club->name;
        $white->forceFill(['club_id' => Club::factory()->create()->id])->save();
        $this->assertSame([['gold' => 1, 'silver' => 0, 'bronze' => 0], $club], [$results($white)['medals'], $results($white)['competitions'][0]['club']['name']]);
        $state = $this->desk->reopen($this->staff, $final, 'Mauvais combattant', 'h1');
        $this->assertNull($results($white)['competitions'][0]['place']);
        $state = $this->desk->correct($this->staff, $final->refresh(), ['target' => 2, 'decision' => 'ippon', 'side' => 'blue', 'sequence' => $state['sequence']], 'h2');
        $this->desk->confirm($this->staff, $final, $state['sequence']);
        $this->assertSame([2, 1], [$results($white)['competitions'][0]['place'], $results($blue)['competitions'][0]['place']]);
        $this->assertSame([false, true], [$results($white)['contests'][0]['won'], $results($blue)['contests'][0]['won']]);

        app(EventService::class)->cancel($this->agent, $this->event->refresh(), 'Salle fermée');
        $this->assertSame([[], []], [$results($white)['competitions'], $results($white)['contests']]);
    }

    public function test_the_athlete_page_counts_wins_losses_ippons_and_penalties(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 2);
        $this->draw(81, 2);
        $this->draw(90, 2);
        $this->start();
        $statistics = fn (?Entry $entry): array => array_values($this->getJson("/api/v1/athletes/{$entry->athlete_id}/results")->assertOk()->json('data.statistics'));

        // Combats, victoires, défaites, ippons, pénalités.
        $first = $this->play(['shido white', 'shido blue', 'shido blue', 'waza_ari white', 'waza_ari white']);
        $this->assertSame([[1, 1, 0, 1, 1], [1, 0, 1, 0, 2]], [$statistics($first->white), $statistics($first->blue)]);
        $second = $this->play(['shido white', 'hansoku_make white']);
        $this->assertSame([[1, 0, 1, 0, 2], [1, 1, 0, 0, 0]], [$statistics($second->white), $statistics($second->blue)]);
        $third = $this->play(['hansoku_make white', 'hansoku_make blue']);
        $this->assertSame([1, 0, 0, 0, 1], $statistics($third->white));
        $this->get("/judokas/{$first->white->athlete_id}")->assertOk()->assertSee('Statistiques')->assertSee('Gagnés par ippon');

        // Un résultat rouvert ne compte plus.
        $this->desk->reopen($this->staff, $third, 'Erreur de table', 's1');
        $this->assertSame([0, 0, 0, 0, 0], $statistics($third->white));
        $this->get("/judokas/{$third->white->athlete_id}")->assertOk()->assertDontSee('Statistiques');
    }

    public function test_an_athlete_out_of_the_places_is_shown_unranked(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 9);
        $this->start();
        $this->finish();
        $placed = array_column(array_column($this->category73()['places'], 'athlete'), 'id');
        $out = Athlete::whereNotIn('id', $placed)->sole();
        $this->get("/judokas/{$out->id}")->assertOk()->assertSee('Non classé')->assertDontSee('En cours');
    }

    public function test_a_corrected_final_corrects_the_podium(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $this->start();
        $this->finish();
        $final = $this->contest(11);
        $manager = User::factory()->role(Role::ClubManager)->create();
        $manager->roleAssignments()->update(['scope_type' => 'club', 'scope_id' => $final->blue->club_id]);

        $state = $this->desk->reopen($this->staff, $final, 'Mauvais combattant', 'r1');
        $this->assertSame([3, 3, 5, 5, 7, 7], array_column($this->category73()['places'], 'place'));
        $state = $this->desk->correct($this->staff, $final->refresh(), ['target' => 2, 'decision' => 'ippon', 'side' => 'blue', 'sequence' => $state['sequence']], 'c1');
        $this->desk->confirm($this->staff, $final, $state['sequence']);
        $this->assertSame([$final->blue_entry_id, $final->white_entry_id], array_slice(array_column($this->category73()['places'], 'entry_id'), 0, 2));
        $this->assertSame('Podium corrigé', $manager->notifications()->sole()->data['title']);
    }

    public function test_a_pool_is_ranked_when_all_its_contests_are_done(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 4);
        $this->draw(81, 1);
        $this->start();
        $this->play(['ippon white']);
        $this->assertSame([], $this->category73()['places']);
        $this->finish();
        $this->assertSame([1, 2, 3, 3], array_column($this->category73()['places'], 'place'));
        // Seul de sa catégorie : premier sans combattre.
        $alone = collect($this->getJson("/api/v1/competitions/{$this->event->id}/results")->json('data.categories'))->firstWhere('id', $this->category(81));
        $this->assertSame([[1], true, 0], [array_column($alone['places'], 'place'), $alone['complete'], $alone['contests_total']]);
    }

    public function test_two_disqualified_finalists_leave_their_places_empty(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $this->start();
        while ($this->schedule->contests($this->event)->whereNull('called_at')->count() > 1) {
            $this->play(['ippon white']);
        }
        $this->play(['hansoku_make white', 'hansoku_make blue']);
        $row = $this->category73();
        $this->assertSame([true, [3, 3, 5, 5, 7, 7]], [$row['complete'], array_column($row['places'], 'place')]);
        $this->get("/calendrier/{$this->event->id}/resultats")->assertOk()->assertSee('Aucun vainqueur');
    }

    public function test_the_public_follows_the_current_contest_live(): void
    {
        $this->draw(73, 8);
        $this->start();
        $contest = $this->next();
        $this->get("/calendrier/{$this->event->id}")->assertOk()->assertDontSee('Résultats en direct');
        $this->calls->call($this->staff, $contest);
        $this->act($contest->refresh(), 'hajime');
        $this->act($contest, 'waza_ari blue', 10);

        $this->get("/calendrier/{$this->event->id}")->assertSee('Résultats en direct');
        $page = $this->get("/calendrier/{$this->event->id}/resultats")->assertOk()->assertSee('En direct')->assertSee($contest->white->person_name)->assertDontSee($this->staff->full_name);
        $page->assertDontSee('Derniers résultats');
        $data = $this->getJson("/api/v1/competitions/{$this->event->id}/results")->assertOk()->assertJsonPath('data.live.0.score.blue.waza_ari', 1)->assertJsonPath('data.latest', [])->json('data.live.0');
        $this->assertSame($contest->id, $data['id']);
        $this->assertArrayNotHasKey('actions', $data['score']);

        $this->desk->confirm($this->staff, $contest, $this->act($contest, 'ippon white')['sequence']);
        $this->getJson("/api/v1/competitions/{$this->event->id}/results")->assertJsonPath('data.live', [])->assertJsonPath('data.latest.0.winner', 'white')->assertJsonPath('data.latest.0.win_reason', 'ippon');
        $played = collect($this->getJson("/api/v1/competitions/{$this->event->id}/draws")->assertOk()->json('data.0.contests'))->firstWhere('id', $contest->id);
        $this->assertSame(['white', 'ippon', 1], [$played['winner'], $played['win_reason'], $played['tatami']]);

        app(EventService::class)->cancel($this->agent, $this->event->refresh(), 'Salle fermée');
        $this->getJson("/api/v1/competitions/{$this->event->id}/results")->assertOk()->assertJsonPath('data', ['live' => [], 'latest' => [], 'categories' => []]);
    }

    public function test_the_official_results_are_printed_with_the_letterhead(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $this->draw(81, 1);
        $this->draw(90, 4);
        $public = "/calendrier/{$this->event->id}/resultats/impression";
        $federal = "/evenements/{$this->event->id}/resultats/impression";
        $this->start();
        // Seule la catégorie sans combat est terminée : les autres ne sortent que pour la fédération, marquées provisoires.
        $this->get($public)->assertOk()->assertSee('−81 kg')->assertDontSee('−73 kg')->assertDontSee('PROVISOIRE');
        $this->actingAs($this->agent)->get($federal)->assertOk()->assertSee('−73 kg')->assertSee('PROVISOIRE')->assertSee('Palmarès provisoire');
        $this->actingAs($this->staff)->get($federal)->assertForbidden();
        $this->finish();
        auth()->logout();

        $final = $this->contest(11);
        $name = mb_strtoupper($final->white->athlete->last_name).', '.$final->white->athlete->first_name;
        $page = $this->get($public)->assertOk()->assertSee('Fédération Camerounaise de Judo')->assertSee('Cameroon Judo Federation')->assertSee('images/federation/logo.png')
            ->assertSee('Palmarès officiel')->assertSeeInOrder(['Hommes', 'Seniors · Résultats finals', '−73 kg', $name, '−81 kg', '−90 kg'])->assertDontSee('PROVISOIRE');
        $page->assertSee('Classement des régions')->assertSee('Délégations engagées')->assertSee('Page 1/2')->assertSee('Page 2/2');
        $this->get("$public?delegations=clubs")->assertOk()->assertSee('Classement des clubs')->assertSee($final->white->club->name);
        $this->get("$public?categories[]={$this->category(90)}")->assertOk()->assertSee('−90 kg')->assertDontSee('−73 kg');
        $this->get("$public?categories[]=inconnue")->assertNotFound();
        $this->get("/calendrier/{$this->event->id}/resultats")->assertSee($public)->assertSee('Imprimer les résultats');
        Livewire::actingAs($this->agent)->test(Contests::class, ['event' => $this->event])->assertSee('Palmarès (PDF)');
        app(EventService::class)->cancel($this->agent, $this->event->refresh(), 'Salle fermée');
        $this->get($public)->assertNotFound();
    }

    public function test_the_delegations_are_ranked_by_medals(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $this->draw(90, 5);
        $this->start();
        $this->finish();
        $standings = app(ResultsService::class)->categories($this->event);
        $table = app(ResultsSheet::class)->delegations($standings, clubs: true);
        $rows = $table['pages'][0];

        $this->assertSame([4, 4, 4], [$table['entered'], $table['placed'], count($rows)]);
        // Deux catégories : or, argent, deux bronzes ; puis 5, 5, 7, 7 dans l'une et 5 dans l'autre.
        $this->assertSame([1 => 2, 2 => 2, 3 => 4, 5 => 3, 7 => 2], collect([1, 2, 3, 5, 7])->mapWithKeys(fn (int $place): array => [$place => array_sum(array_column(array_column($rows, 'counts'), $place))])->all());
        $sorted = $rows;
        usort($sorted, fn (array $a, array $b): int => array_values($b['counts']) <=> array_values($a['counts']));
        $this->assertSame(array_column($sorted, 'counts'), array_column($rows, 'counts'));
        $this->assertSame(1, $rows[0]['rank']);

        $cards = app(ResultsSheet::class)->pages($standings, clubs: false)[0]['cards'];
        $this->assertSame([1, 2, 3, 3, 5, 5, 7, 7], array_column($cards[1]['rows'], 'place'));
        // Cinq athlètes : les trois dernières lignes restent vides.
        $this->assertSame([5, ''], [count(array_filter(array_column($cards[1]['rows'], 'name'))), $cards[1]['rows'][5]['name']]);
    }
}
