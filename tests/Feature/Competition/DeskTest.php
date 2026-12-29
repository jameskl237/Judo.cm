<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Events\ContestUpdated;
use App\Livewire\Competition\Contests;
use App\Livewire\Competition\Desk;
use App\Models\Athlete;
use App\Models\AuditLog;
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
use App\Services\Competition\ScheduleService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Pupitre : temps, immobilisations, scores et fins de combat (CMP-10 à CMP-13). */
class DeskTest extends TestCase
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

    private function assertInvalid(string $key, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());

            return;
        }
        $this->fail("Une erreur sur $key était attendue");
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

    /** Le premier combat du tatami 1, appelé. */
    private function called(): Contest
    {
        $this->draw(73, 8);
        $this->start();
        $contest = $this->next();
        $this->calls->call($this->staff, $contest);

        return $contest->refresh();
    }

    /** @return array<string, mixed> */
    private function act(Contest $contest, string $action, float $after = 0): array
    {
        $this->travel((int) ($after * 1000))->milliseconds();
        [$type, $side] = [...explode(' ', $action), null];

        return $this->desk->act($this->staff, $contest, ['type' => $type, 'side' => $side], 'cle-'.ContestAction::count());
    }

    public function test_a_contest_runs_from_hajime_to_the_confirmed_result(): void
    {
        Events::fake([ContestUpdated::class]);
        $contest = $this->called();
        $state = $this->act($contest, 'hajime');
        $this->assertSame([true, 0, 240_000, 240_000, 20_000], [$state['running'], $state['clock_ms'], $state['duration_ms'], $state['next_ms'], $state['hold_ms']]);
        $this->act($contest, 'waza_ari white', 12.345);
        $this->act($contest, 'osaekomi white', 10);
        $this->travel(9999)->milliseconds();
        $this->assertNull($this->desk->show($this->staff, $contest)['end']);
        $this->travel(5)->seconds();
        $state = $this->desk->show($this->staff, $contest);
        $this->assertSame(['winner' => 'white', 'reason' => 'two_waza_ari', 'label' => 'deux waza-ari'], $state['end']);
        $this->assertSame([32_345, 2], [$state['clock_ms'], $state['white']['waza_ari']]);
        // Rien n'est écrit tant que l'opérateur n'a pas confirmé.
        $this->assertSame(['in_progress', null], [$contest->refresh()->state->value, $contest->winner_entry_id]);
        $this->assertInvalid('action', fn () => $this->desk->confirm($this->staff, $contest, 2));
        $this->assertSame('finished', $this->desk->confirm($this->staff, $contest, 3)['state']);
        $contest->refresh();
        $this->assertSame([$contest->white_entry_id, 'two_waza_ari', $this->staff->id], [$contest->winner_entry_id, $contest->win_reason->value, $contest->confirmed_by_id]);
        $this->assertInvalid('action', fn () => $this->act($contest, 'undo'));
        $this->desk->confirm($this->staff, $contest, 3);
        $this->assertSame(1, AuditLog::where('action', 'combats.resultat')->count());

        $action = $contest->actions()->where('type', 'waza_ari')->sole();
        $this->assertSame([12_345, 'white', $this->staff->id, '345'], [$action->clock_ms, $action->side, $action->operator_id, $action->occurred_at->format('v')]);
        foreach (['contest.clock' => 1, 'contest.score' => 2, 'contest.ended' => 1] as $name => $count) {
            $this->assertCount($count, Events::dispatched(ContestUpdated::class, fn (ContestUpdated $event): bool => $event->broadcastAs() === $name), $name);
        }
        Events::assertDispatched(ContestUpdated::class, fn (ContestUpdated $event): bool => array_map(fn ($channel) => $channel->name, $event->broadcastOn()) === ["competition.{$this->event->id}", "tatami.{$this->event->id}.1"]
            && ! array_intersect_key($event->broadcastWith(), ['actions' => 1, 'possible' => 1]));
        // Le tirage publié reste vérifiable.
        $this->assertTrue($this->draws->verify($contest->draw->refresh()));
    }

    public function test_the_same_key_counts_once(): void
    {
        $contest = $this->called();
        $this->act($contest, 'hajime');
        $shido = fn (string $type = 'shido') => $this->desk->act($this->staff, $contest, ['type' => $type, 'side' => 'blue'], 'unique');
        $this->assertSame(1, $shido()['blue']['shido']);
        $this->assertSame([1, 2], [$shido()['blue']['shido'], $contest->actions()->count()]);
        $this->assertInvalid('action', fn () => $shido('yuko'));
        $this->assertInvalid('key', fn () => $this->desk->act($this->staff, $contest, ['type' => 'matte'], null));
    }

    public function test_an_undone_action_stays_in_the_history(): void
    {
        $contest = $this->called();
        $this->act($contest, 'hajime');
        $this->act($contest, 'ippon blue', 20);
        $state = $this->act($contest, 'undo', 5);
        $this->assertSame([null, 20_000, false, 'Hajime'], [$state['end'], $state['clock_ms'], $state['running'], $state['last']]);
        $this->assertSame(['Hajime', 'Ippon bleu', 'Annulé : Ippon bleu'], array_column($state['actions'], 'label'));
        $this->assertSame([false, true, false], array_column($state['actions'], 'cancelled'));
        $this->assertSame('Ippon', AuditLog::where('action', 'combats.correction')->sole()->details['action']);
        // Un autre poste ne peut pas annuler ce qu'il n'a pas vu.
        $this->assertInvalid('action', fn () => $this->desk->act($this->staff, $contest, ['type' => 'undo', 'sequence' => 2], 'autre'));
        $this->act($contest, 'undo');
        $this->assertSame('pending', $contest->refresh()->state->value);
    }

    public function test_only_the_current_contest_of_an_open_competition_is_played(): void
    {
        $this->draw(73, 8);
        $this->start();
        [$first, $second] = [$this->next(), $this->schedule->contests($this->event)->where(['tatami' => 1, 'running_order' => 2])->sole()];
        $this->assertInvalid('action', fn () => $this->act($first, 'hajime'));
        $this->calls->call($this->staff, $first);
        $this->act($first, 'hajime');
        // On n'appelle pas le suivant, et on n'annule pas l'appel, pendant le combat.
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $second));
        $this->assertInvalid('schedule', fn () => $this->calls->cancel($this->staff, $first));
        // Un réglage changé en cours de route ne change pas ce combat.
        $this->schedule->configure($this->staff, $this->event, ['minutes' => 2]);
        config(['contest.shido_limit' => 1]);
        $state = $this->act($first, 'shido white');
        $this->assertSame([240_000, null], [$state['duration_ms'], $state['end']]);
        $this->schedule->plan($this->staff, $this->event->refresh());
        $this->desk->confirm($this->staff, $first, $this->act($first, 'forfeit blue')['sequence']);
        $this->calls->call($this->staff, $second);
        $this->assertSame(120_000, $this->desk->show($this->staff, $second->fresh())['duration_ms']);
        $this->assertInvalid('action', fn () => $this->act($first, 'hajime'));
        app(EventService::class)->cancel($this->agent, $this->event->refresh(), 'Salle fermée');
        $this->assertInvalid('action', fn () => $this->act($second, 'hajime'));
    }

    public function test_the_desk_screen_shows_the_called_contest(): void
    {
        $this->draw(73, 8);
        $this->start();
        $first = $this->next();
        Livewire::actingAs($this->staff)->test(Desk::class, ['event' => $this->event, 'tatami' => 1])->assertSee('Aucun combat appelé')->call('callNext', $first->id)->assertHasNoErrors()
            ->assertSee('Combat '.$first->number)->assertSee($first->white->athlete->first_name)->assertSee('Hansoku-make')->assertDontSee('Appeler le combat');
        $this->desk->confirm($this->staff, $first, $this->act($first->refresh(), 'forfeit white')['sequence']);
        $this->actingAs($this->staff)->get("/pupitre/{$this->event->id}/1")->assertOk();
        Livewire::actingAs($this->staff)->test(Desk::class, ['event' => $this->event, 'tatami' => 1])->assertSee('Nouveau combat')
            ->assertSet('nextId', $this->next()->id)->assertSet('nextNumber', $this->next()->number)->assertSet('nextCategory', 'Hommes −73 kg');
        $this->get("/pupitre/{$this->event->id}/3")->assertNotFound();
        Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])->assertSee('Terminé')->assertSee("Vainqueur : {$first->blue->person_name}")->assertSee('forfait')->assertDontSee('Annuler l’appel');
    }

    public function test_the_desk_works_from_the_page_and_the_api(): void
    {
        $contest = $this->called();
        $url = "/api/v1/contests/{$contest->id}";
        $body = ['type' => 'hajime'];
        $this->postJson("$url/actions", $body)->assertUnauthorized();
        $this->postJson("/pupitre/combats/{$contest->id}/actions", $body)->assertUnauthorized();
        foreach ([User::factory()->role(Role::Coach, $this->clubs[0]->id)->create(), User::factory()->role(Role::TechnicalStaff)->create()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson("$url/actions")->assertForbidden();
            $this->postJson("$url/actions", $body, ['Idempotency-Key' => 'a'])->assertForbidden();
            $this->postJson("$url/confirm", ['sequence' => 1])->assertForbidden();
        }
        Sanctum::actingAs($this->staff);
        $this->postJson("$url/actions", $body)->assertUnprocessable()->assertJsonValidationErrors('key');
        $this->postJson("$url/actions", ['type' => 'yuko'], ['Idempotency-Key' => 'a'])->assertJsonValidationErrors('side');
        $this->postJson("$url/actions", $body, ['Idempotency-Key' => 'a'])->assertOk()->assertJsonPath('data.running', true);
        auth()->forgetGuards();
        $this->actingAs($this->staff);
        $this->postJson("/pupitre/combats/{$contest->id}/actions", ['type' => 'ippon', 'side' => 'blue'], ['Idempotency-Key' => 'b'])->assertOk()->assertJsonPath('data.end.winner', 'blue');
        $this->postJson("/pupitre/combats/{$contest->id}/resultat", ['sequence' => 2])->assertOk()->assertJsonPath('data.possible', []);
        $this->getJson("/pupitre/combats/{$contest->id}")->assertOk()->assertJsonPath('data.state', 'finished');
    }

    public function test_the_public_scoreboard_follows_the_desk_without_an_account(): void
    {
        $this->draw(73, 8);
        $this->start();
        $contest = $this->next();
        $page = "/tableau/{$this->event->id}/1";
        $this->get($page)->assertOk()->assertSee('Tatami 1')->assertSee('Premier combat');
        $this->getJson("/tableau/combats/{$contest->id}")->assertNotFound();
        $this->calls->call($this->staff, $contest);
        $this->act($contest->refresh(), 'hajime');
        $this->act($contest, 'waza_ari blue', 10);
        $this->act($contest, 'shido white');
        $this->get($page)->assertOk()->assertSee($contest->white->athlete->first_name)->assertSee($contest->blue->club->name)->assertDontSee($this->staff->full_name)->assertDontSee('Annuler');
        $data = $this->getJson("/tableau/combats/{$contest->id}")->assertOk()->assertJsonPath('data.blue.waza_ari', 1)->assertJsonPath('data.white.shido', 1)->assertJsonPath('data.running', true)->json('data');
        $this->assertArrayNotHasKey('actions', $data);
        $this->assertArrayNotHasKey('possible', $data);
        $this->get("/tableau/{$this->event->id}/3")->assertNotFound();
        app(EventService::class)->cancel($this->agent, $this->event->refresh(), 'Salle fermée');
        $this->getJson("/tableau/combats/{$contest->id}")->assertNotFound();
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

    public function test_winners_and_losers_move_through_the_draw_to_the_final(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $draw = $this->draw(73, 8);
        $this->start();
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $this->contest(5)));
        $played = [];
        while ($this->schedule->contests($this->event)->whereNull('called_at')->exists()) {
            $contest = $this->play(['ippon white']);
            $played[$contest->number] = $contest;
        }
        $this->assertCount(11, $played);
        foreach ($played as $contest) {
            $this->assertSame($contest->white_entry_id, $contest->winner_entry_id);
            foreach (['white', 'blue'] as $side) {
                if ($from = $contest->{"{$side}_from"}) {
                    [$kind, $number] = explode(':', $from);
                    $this->assertSame($kind === 'winner' ? $played[$number]->white_entry_id : $played[$number]->blue_entry_id, $contest->{"{$side}_entry_id"}, "combat {$contest->number}, $from");
                }
            }
        }
        $this->assertStringContainsString('combat', AuditLog::where('action', 'combats.resultat')->oldest('id')->first()->details['suite']);
        // Le tableau tiré n'a pas changé : son empreinte reste vraie.
        $this->assertTrue($this->draws->verify($draw->fresh('contests')));
        $this->get("/calendrier/{$this->event->id}/tirages")->assertOk()->assertSee('ippon')->assertSee('terminé')->assertDontSee('Vainqueur combat');
        // La page ouverte après la fin affiche le résultat sans rejouer l'animation.
        $this->get("/tableau/{$this->event->id}/1")->assertOk()->assertSee('win-ippon')->assertSee('win-winner')->assertSee('Winner');
    }

    public function test_the_opponent_goes_through_when_both_fighters_are_out(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $this->start();
        $this->assertNull($this->play(['hansoku_make white', 'hansoku_make blue'])->winner_entry_id);
        $this->assertSame('pending', $this->contest(7)->state->value);
        $second = $this->play(['yuko blue', 'forfeit white']);
        // La demi-finale se gagne sans adversaire, et le repêchage du perdant aussi.
        $semi = $this->schedule->contests($this->event)->where('white_from', "winner:{$this->contest(1)->number}")->orWhere('blue_from', 'winner:1')->first();
        $this->assertSame(['finished', $second->winner_entry_id, 'forfeit'], [$semi->state->value, $semi->winner_entry_id, $semi->win_reason->value]);
        $this->assertTrue($this->schedule->contests($this->event)->get()->contains(fn (Contest $contest): bool => $contest->comesFrom($semi) && in_array($second->winner_entry_id, [$contest->white_entry_id, $contest->blue_entry_id], true)));
        // Un combat gagné sans adversaire ne s'appelle pas.
        $this->play(['ippon white']);
        $this->play(['ippon white']);
        $this->assertFalse($this->calls->board($this->event)['tatamis'][1]['next']->contains('id', $semi->id));
        while ($next = $this->calls->board($this->event)['tatamis'][1]['next']->first()) {
            $this->calls->call($this->staff, $next);
            $this->desk->confirm($this->staff, $next, $this->act($next->refresh(), 'forfeit blue')['sequence']);
        }
        $this->assertSame(0, $this->schedule->contests($this->event)->where('state', '!=', 'finished')->count());
    }

    public function test_the_first_two_of_each_pool_go_to_the_bracket(): void
    {
        $this->draws->configure($this->agent, $this->event, ['pool_max' => 2, 'groups_max' => 16, 'seeds' => 0, 'separate_clubs' => true, 'separate_regions' => false]);
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 6);
        $this->start();
        $wins = [];
        while ($this->next()->phase->value === 'pool') {
            // Le plus petit identifiant gagne toujours : le classement est connu d'avance.
            $contest = $this->next();
            $side = $contest->white_entry_id < $contest->blue_entry_id ? 'white' : 'blue';
            $contest = $this->play(["waza_ari $side", "waza_ari $side"]);
            $wins[$contest->pool][$contest->winner_entry_id] = ($wins[$contest->pool][$contest->winner_entry_id] ?? 0) + 1;
        }
        foreach ($this->schedule->contests($this->event)->where('phase', 'bracket')->where('round', 4)->get() as $contest) {
            foreach (['white', 'blue'] as $side) {
                [, $pool, $rank] = explode(':', $contest->{"{$side}_from"});
                $this->assertSame(3 - (int) $rank, $wins[$pool][$contest->{"{$side}_entry_id"}]);
            }
        }
    }
}
