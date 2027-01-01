<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Events\ContestUpdated;
use App\Livewire\Competition\Contests;
use App\Livewire\Competition\Desk;
use App\Livewire\Federation\Settings;
use App\Models\AgeCategory;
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
use App\Services\Competition\ContestRulesService;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Competition\ScheduleService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Pupitre : temps, immobilisations, scores et fins de combat (CMP-10 à CMP-14). */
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

    /** @param array<string, mixed> $values */
    private function rules(array $values, string $age = 'Seniors'): void
    {
        app(ContestRulesService::class)->save($this->admin(), [AgeCategory::where('name', 'like', "$age%")->sole()->id => $values]);
    }

    private function admin(): User
    {
        return User::firstWhere('email', 'admin-regles@judo.test') ?? User::factory()->role(Role::Administrator)->create(['email' => 'admin-regles@judo.test']);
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
        $this->postJson("/pupitre/combats/{$contest->id}/resultat", ['sequence' => 2])->assertOk()->assertJsonPath('data.possible', ['reopen']);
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

    public function test_the_desk_and_the_scoreboard_know_when_to_sound(): void
    {
        $contest = $this->called();
        $state = $this->act($contest, 'hajime');
        $start = now()->getTimestampMs();
        $this->assertSame([null, ['type' => 'time', 'at' => $start + 240_000, 'in' => 240_000]], [$state['signal'], $state['due']]);
        $this->assertSame(['type' => 'hold', 'at' => $start + 30_000, 'in' => 20_000], $this->act($contest, 'osaekomi blue', 10)['due']);

        // L'immobilisation va au bout sans aucune action : les deux écrans l'apprennent en relisant l'état.
        $this->travel(21)->seconds();
        $signal = ['type' => 'hold', 'at' => $start + 30_000, 'ago' => 1000];
        $this->getJson("/tableau/combats/{$contest->id}")->assertOk()->assertJsonPath('data.signal', $signal)->assertJsonPath('data.due', null);
        $this->assertSame($signal, $this->desk->show($this->staff, $contest->fresh())['signal']);
    }

    public function test_each_screen_can_turn_its_sound_on(): void
    {
        $contest = $this->called();
        $this->get("/tableau/{$this->event->id}/1")->assertOk()->assertSee('data-screen="board"', false)->assertSee('data-sound', false);
        $this->actingAs($this->staff)->get(route('desk', [$this->event, 1]))->assertOk()->assertSee('data-screen="desk"', false)->assertSee('data-sound', false);
        $this->assertNotNull($contest->called_at);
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

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function correct(Contest $contest, int $target, ?string $decision = null, array $input = []): array
    {
        [$type, $side] = [...explode(' ', (string) $decision), null];

        return $this->desk->correct($this->staff, $contest, ['target' => $target, 'decision' => $type ?: null, 'side' => $side, ...$input], 'correction-'.ContestAction::count());
    }

    public function test_a_past_decision_is_corrected_at_its_own_time(): void
    {
        $contest = $this->called();
        $this->act($contest, 'hajime');
        $this->act($contest, 'waza_ari blue', 10);
        $this->act($contest, 'shido white', 5);
        // Le temps tourne : l'arbitre arrête d'abord le combat.
        $this->assertInvalid('action', fn () => $this->correct($contest, 2, 'yuko blue'));
        $this->act($contest, 'matte', 5);
        $this->assertInvalid('action', fn () => $this->correct($contest, 2, 'waza_ari blue'));
        $this->assertInvalid('action', fn () => $this->correct($contest, 2, 'shido blue'));
        $this->assertInvalid('action', fn () => $this->correct($contest, 1));
        $this->assertInvalid('action', fn () => $this->correct($contest, 2, 'yuko blue', ['sequence' => 3]));

        // Mauvais combattant : les autres actions et le temps restent.
        $this->travel(30)->seconds();
        $state = $this->correct($contest, 2, 'yuko white');
        $this->assertSame([0, 1, 1, 20_000, false], [$state['blue']['waza_ari'], $state['white']['yuko'], $state['white']['shido'], $state['clock_ms'], $state['running']]);
        $line = end($state['actions']);
        $this->assertSame(['Corrigé : Waza-ari bleu → Yuko blanc', '0:10'], [$line['label'], $line['time']]);
        $this->assertTrue($state['actions'][1]['cancelled']);

        // La correction se corrige aussi ; retirée, la décision ne compte plus.
        $state = $this->correct($contest, 5);
        $this->assertSame([0, 0], [$state['white']['yuko'], $state['blue']['waza_ari']]);
        $this->assertSame('Retiré : Yuko blanc', end($state['actions'])['label']);
        $this->assertSame(['Waza-ari bleu', 'Yuko blanc'], [AuditLog::where('action', 'combats.decision')->oldest('id')->first()->details['avant'], AuditLog::where('action', 'combats.decision')->oldest('id')->first()->details['apres']]);
        // Le combat reprend là où il s'était arrêté.
        $this->act($contest, 'hajime');
        $this->assertSame(25_000, $this->act($contest, 'matte', 5)['clock_ms']);
    }

    public function test_a_corrected_ippon_puts_the_contest_back_in_play_and_a_shido_can_end_it(): void
    {
        $contest = $this->called();
        $this->act($contest, 'hajime');
        $this->assertSame('blue', $this->act($contest, 'ippon blue', 20)['end']['winner']);
        $state = $this->correct($contest, 2, 'waza_ari blue');
        $this->assertSame([null, 1, 20_000], [$state['end'], $state['blue']['waza_ari'], $state['clock_ms']]);
        $this->assertContains('hajime', $state['possible']);
        $this->act($contest, 'hajime');
        $this->act($contest, 'shido white', 5);
        $this->act($contest, 'matte');
        $this->assertSame(['winner' => 'blue', 'reason' => 'penalties'], array_diff_key($this->correct($contest, 5, 'hansoku_make white')['end'], ['label' => 1]));
    }

    public function test_a_confirmed_result_is_reopened_and_the_draw_follows(): void
    {
        Events::fake([ContestUpdated::class]);
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $draw = $this->draw(73, 8);
        $this->start();
        $contest = $this->play(['ippon white']);
        [$white, $blue] = [$contest->white_entry_id, $contest->blue_entry_id];
        $placed = fn (string $entry): int => $this->schedule->contests($this->event)->whereKeyNot($contest->id)->where(fn ($query) => $query->where('white_entry_id', $entry)->orWhere('blue_entry_id', $entry))->count();
        $this->assertSame([1, 1], [$placed($white), $placed($blue)]);

        $this->assertInvalid('reason', fn () => $this->desk->reopen($this->staff, $contest, 'x', 'r1'));
        $state = $this->desk->reopen($this->staff, $contest, 'Mauvais combattant', 'r1');
        $this->assertSame(['in_progress', true, 'white'], [$state['state'], $state['reopened'], $state['end']['winner']]);
        $this->assertSame([0, 0], [$placed($white), $placed($blue)]);
        $this->assertStringContainsString('Motif : Mauvais combattant', end($state['actions'])['label']);
        // La même demande, envoyée deux fois, ne compte qu'une fois.
        $this->assertSame($state['sequence'], $this->desk->reopen($this->staff, $contest, 'Mauvais combattant', 'r1')['sequence']);
        Events::assertDispatchedTimes(ContestUpdated::class, 4);

        // Rien d'autre ne s'appelle avant la nouvelle validation.
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $this->next()));
        $this->desk->confirm($this->staff, $contest, $this->correct($contest, 2, 'ippon blue')['sequence']);
        $this->assertSame($blue, $contest->refresh()->winner_entry_id);
        $following = $this->schedule->contests($this->event)->get()->first(fn (Contest $row): bool => in_array("winner:{$contest->number}", [$row->white_from, $row->blue_from], true));
        $this->assertContains($blue, [$following->white_entry_id, $following->blue_entry_id]);
        $this->assertTrue($this->draws->verify($draw->fresh('contests')));
        $this->assertSame(1, AuditLog::where('action', 'combats.reouverture')->count());
    }

    public function test_the_desk_acts_at_once_without_any_question(): void
    {
        $contest = $this->called();
        $this->actingAs($this->staff)->get("/pupitre/{$this->event->id}/1")->assertOk()->assertSee('Aller au golden score')->assertDontSee('<dialog', false)->assertDontSee('wire:confirm', false);
        $this->act($contest, 'hajime');
        $state = $this->act($contest, 'golden_score', 60);
        $this->assertSame([true, false, 0], [$state['golden'], $state['running'], $state['clock_ms']]);
        $this->act($contest, 'hajime', 5);
        $this->desk->confirm($this->staff, $contest, $this->act($contest, 'yuko white', 20)['sequence']);
        // La durée compte le temps vraiment combattu : 60 s, puis 20 s de golden score.
        $this->assertSame(80_000, $contest->refresh()->result['ms']);
        // Le pupitre rouvre sans demander de motif.
        $url = "/pupitre/combats/{$contest->id}/reouverture";
        $state = $this->postJson($url, [], ['Idempotency-Key' => 'r'])->assertOk()->assertJsonPath('data.state', 'in_progress')->json('data');
        $this->assertStringNotContainsString('Motif', end($state['actions'])['label']);
    }

    public function test_a_result_stays_when_the_next_contest_is_already_called(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $this->start();
        $first = $this->play(['ippon white']);
        while (! $this->next()->comesFrom($first)) {
            $this->play(['ippon white']);
        }
        $next = $this->next();
        $this->calls->call($this->staff, $next);
        $this->assertInvalid('action', fn () => $this->desk->reopen($this->staff, $first, 'Erreur de saisie', 'r1'));
        // L'appel annulé, le résultat se corrige.
        $this->calls->cancel($this->staff, $next->refresh());
        $this->assertSame('in_progress', $this->desk->reopen($this->staff, $first, 'Erreur de saisie', 'r1')['state']);
    }

    public function test_corrections_from_the_pages_and_the_api(): void
    {
        $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]);
        $this->draw(73, 8);
        $this->start();
        $old = $this->play(['ippon white']);
        $this->play(['yuko blue', 'forfeit white']);

        Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])->assertSee('Corriger le résultat')
            ->call('askReopen', $old->id)->call('reopen')->assertHasErrors('reason')
            ->set('reason', 'Ippon donné au mauvais combattant')->call('reopen')->assertRedirect(route('desk', [$this->event, 1]));
        // Le pupitre et l'écran d'appel reviennent au combat rouvert, même si un autre a été appelé après.
        $this->assertTrue($this->desk->current($this->event, 1)->is($old));
        $this->assertTrue($this->calls->board($this->event)['tatamis'][1]['current']->is($old));
        $this->actingAs($this->staff)->get("/pupitre/{$this->event->id}/1")->assertOk()->assertSee('Combat '.$old->number)->assertSee('Quelle décision corriger');

        $url = "/api/v1/contests/{$old->id}";
        $body = ['target' => 2, 'decision' => 'ippon', 'side' => 'blue', 'sequence' => 3];
        Sanctum::actingAs(User::factory()->role(Role::Coach, $this->clubs[0]->id)->create());
        $this->postJson("$url/corrections", $body, ['Idempotency-Key' => 'c'])->assertForbidden();
        $this->postJson("$url/reopen", ['reason' => 'Erreur'], ['Idempotency-Key' => 'c'])->assertForbidden();
        Sanctum::actingAs($this->staff);
        $this->postJson("$url/corrections", $body)->assertJsonValidationErrors('key');
        $this->postJson("$url/corrections", $body, ['Idempotency-Key' => 'c'])->assertOk()->assertJsonPath('data.end.winner', 'blue');
        $this->postJson("$url/confirm", ['sequence' => 4])->assertOk()->assertJsonPath('data.state', 'finished');
        // Une fois la compétition annulée, plus rien ne se corrige.
        app(EventService::class)->cancel($this->agent, $this->event->refresh(), 'Salle fermée');
        $this->postJson("$url/reopen", ['reason' => 'Erreur'], ['Idempotency-Key' => 'd'])->assertUnprocessable();
    }

    public function test_each_age_category_has_its_own_rules(): void
    {
        $this->rules(['minutes' => '3', 'golden_minutes' => '0', 'yuko_seconds' => '', 'waza_ari_seconds' => '8', 'ippon_seconds' => '15', 'shido_limit' => '2']);
        $this->rules(['minutes' => '2'], 'Juniors');
        $this->assertSame(['minutes' => 3, 'golden_minutes' => 0, 'waza_ari_seconds' => 8, 'ippon_seconds' => 15, 'shido_limit' => 2], AgeCategory::firstWhere('name', 'Seniors')->contest_rules);
        $contest = $this->called();
        $state = $this->act($contest, 'hajime');
        $this->assertSame([180_000, 2, 15_000], [$state['duration_ms'], $state['shido_limit'], $state['hold_ms']]);
        $this->assertEquals(['duration_ms' => 180_000, 'golden_ms' => 0, 'yuko_ms' => 5000, 'waza_ari_ms' => 8000, 'ippon_ms' => 15_000, 'waza_ari_for_ippon' => 2, 'shido_limit' => 2], $contest->fresh()->rules);

        // Le combat commencé garde ses règles, et la compétition commencée son ordre.
        $this->rules(['minutes' => null, 'golden_minutes' => null, 'shido_limit' => null]);
        $this->assertNotNull($this->event->fresh()->contests_planned_at);
        $this->assertInvalid('action', fn () => $this->act($contest, 'decision white'));
        $this->travel(4)->minutes();
        $state = $this->desk->show($this->staff, $contest->fresh());
        $this->assertTrue($state['awaiting']);
        $this->assertContains('decision:white', $state['possible']);
        $this->assertNotContains('hajime', $state['possible']);
        $this->assertNull($state['end']);

        $state = $this->act($contest, 'decision white');
        $this->assertSame(['winner' => 'white', 'reason' => 'decision', 'label' => 'décision des arbitres'], $state['end']);
        // Mauvais combattant : la décision se corrige comme les autres.
        $state = $this->correct($contest, $state['sequence'], 'decision blue');
        $this->assertSame('blue', $state['end']['winner']);
        $this->desk->confirm($this->staff, $contest, $state['sequence']);
        $contest->refresh();
        $this->assertSame([$contest->blue_entry_id, 'decision'], [$contest->winner_entry_id, $contest->win_reason->value]);
    }

    public function test_a_new_duration_asks_for_a_new_plan_before_the_competition(): void
    {
        $this->draw(73, 4);
        $this->schedule->plan($this->staff, $this->event);
        $category = $this->event->categories()->find($this->category(73));
        $this->rules(['shido_limit' => 2]);
        $this->rules(['minutes' => 2], 'Juniors');
        $this->assertNotNull($this->event->fresh()->contests_planned_at);
        $this->rules(['minutes' => 3]);
        $this->assertNull($this->event->fresh()->contests_planned_at);
        $this->assertSame(3, $this->schedule->minutes($this->event->fresh(), $category->fresh()));
        // La durée choisie par l'organisateur pour cette catégorie passe avant.
        $this->schedule->configure($this->staff, $this->event->fresh(), ['categories' => [$category->id => ['minutes' => 5]]]);
        $this->assertSame(5, $this->schedule->minutes($this->event->fresh(), $category->fresh()));
        Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event->fresh()])->assertSeeHtml('placeholder="3"');
    }

    public function test_only_an_administrator_sets_the_rules(): void
    {
        $age = AgeCategory::firstWhere('name', 'Minimes')->id;
        $screen = Livewire::actingAs($this->admin())->test(Settings::class, ['section' => 'regles-combat'])->assertSee('Règles de combat')->assertSee('Minimes');
        foreach (['minutes' => 11, 'golden_minutes' => -1, 'shido_limit' => 1, 'yuko_seconds' => 'x'] as $field => $value) {
            $screen->set("rules.$age.$field", $value)->call('saveRules')->assertHasErrors("rules.$age.$field")->set("rules.$age.$field", '');
        }
        $screen->set("rules.$age.yuko_seconds", 10)->call('saveRules')->assertHasErrors("rules.$age.ippon_seconds")->set("rules.$age.yuko_seconds", '');
        $this->assertNull(AgeCategory::find($age)->contest_rules);
        $screen->set("rules.$age.golden_minutes", '0')->call('saveRules')->assertHasNoErrors()->assertSet("rules.$age.golden_minutes", 0);
        $this->assertSame(['golden_minutes' => 0], AgeCategory::find($age)->contest_rules);
        $this->assertSame(1, AuditLog::where('action', 'parametres.modification')->count());
        $screen->call('saveRules');
        $this->assertSame(1, AuditLog::where('action', 'parametres.modification')->count());

        $this->assertInvalid('rules', fn () => app(ContestRulesService::class)->save($this->admin(), ['inconnue' => ['minutes' => 3]]));
        $this->expectException(AuthorizationException::class);
        app(ContestRulesService::class)->save($this->agent, [$age => ['minutes' => 3]]);
    }
}
