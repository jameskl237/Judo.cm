<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Events\ContestCalled;
use App\Livewire\Competition\CallScreen;
use App\Livewire\Competition\Contests;
use App\Livewire\Competition\RunningOrder;
use App\Livewire\Identity\Alerts;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Licence;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Athletes\FollowService;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Competition\RefereeService;
use App\Services\Competition\ScheduleService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Appel des combats et ordre de passage (CMP-09). */
class CallTest extends TestCase
{
    use RefreshDatabase;

    private DrawService $draws;

    private RefereeService $referees;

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
        [$this->draws, $this->schedule, $this->referees] = [app(DrawService::class), app(ScheduleService::class), app(RefereeService::class)];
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

    private function referee(?Club $club = null, bool $designated = true): User
    {
        $user = User::factory()->role(Role::Referee)->create();
        if ($club) {
            (new Licence)->forceFill(['user_id' => $user->id, 'club_id' => $club->id, 'season_id' => Season::whereDate('starts_on', '<=', '2027-03-14')->whereDate('ends_on', '>=', '2027-03-14')->firstOrFail()->id, 'function' => 'referee', 'amount' => 0, 'status' => 'validated'])->save();
        }
        if ($designated) {
            $user->roleAssignments()->create(['role' => 'referee', 'scope_type' => 'event', 'scope_id' => $this->event->id]);
        }

        return $user;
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

    public function test_contests_are_called_in_order_on_the_planned_day(): void
    {
        Events::fake([ContestCalled::class]);
        $this->draw(73, 8);
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $this->contest(1)));
        $this->schedule->plan($this->staff, $this->event);
        $first = $this->next();
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $first));
        $this->start();
        $first = $this->next();
        $second = $this->schedule->contests($this->event)->where(['tatami' => 1, 'running_order' => 2])->sole();
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $second));
        $this->calls->call($this->staff, $first);
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $first));
        Events::assertDispatched(ContestCalled::class, fn (ContestCalled $event): bool => $event->broadcastOn()->name === "competition.{$this->event->id}"
            && $event->broadcastAs() === 'contest.called' && $event->broadcastWith()['contest_id'] === $first->id);

        $board = $this->calls->board($this->event);
        $this->assertTrue($board['tatamis'][1]['current']->is($first));
        $this->assertNull($board['tatamis'][2]['current']);
        $this->calls->call($this->staff, $second);
        $this->assertInvalid('schedule', fn () => $this->calls->cancel($this->staff, $first));
        $this->calls->cancel($this->staff, $second);
        $this->assertTrue($this->calls->board($this->event)['tatamis'][1]['current']->is($first));
        $this->assertSame([2, 1], [AuditLog::where('action', 'combats.appel')->count(), AuditLog::where('action', 'combats.appel_annule')->count()]);
    }

    /** Le combat appelé se termine : Bleu ne se présente pas. */
    private function finish(Contest $contest): void
    {
        $desk = app(DeskService::class);
        $desk->confirm($this->staff, $contest, $desk->act($this->staff, $contest->refresh(), ['type' => 'forfeit', 'side' => 'blue'], 'forfait')['sequence']);
    }

    public function test_a_contest_waits_for_the_results_that_name_its_fighters(): void
    {
        $this->draw(73, 8);
        $this->start();
        while (($first = $this->next(1))->white_entry_id && $first->blue_entry_id) {
            $this->calls->call($this->staff, $first);
            $this->finish($first);
        }
        // Rien n'est joué sur le tatami 2 : la suite du tatami 1 attend.
        $this->assertInvalid('schedule', fn () => $this->calls->call($this->staff, $this->next(1)));
        for ($i = 0; $i < 11 && $this->schedule->contests($this->event)->whereNull('called_at')->exists(); $i++) {
            foreach ([1, 2] as $tatami) {
                try {
                    $contest = $this->next($tatami);
                    $this->calls->call($this->staff, $contest);
                    $this->finish($contest);
                } catch (ValidationException|ModelNotFoundException) {
                }
            }
        }
        $this->assertSame(11, $this->schedule->contests($this->event)->whereNotNull('called_at')->count());
    }

    public function test_expected_times_follow_the_delay_of_each_tatami(): void
    {
        $this->draw(73, 8);
        $this->start();
        $hour = fn (Contest $contest): string => $this->calls->board($this->event)['expected'][$contest->id]->format('H:i');
        $this->travelTo('2027-03-14 08:15');
        $first = $this->next();
        $this->assertSame('08:15', $hour($first));
        $this->calls->call($this->staff, $first);
        $second = $this->next();
        $this->assertSame($second->planned_at->addMinutes(15)->format('H:i'), $hour($second));
        $this->travelTo('2027-03-14 08:40');
        $this->assertSame('08:40', $hour($second));
        $this->travelTo('2027-03-13 20:00');
        $this->assertSame($second->planned_at->format('H:i'), $hour($second));
    }

    public function test_a_started_day_keeps_its_order(): void
    {
        $draw = $this->draw(73, 8);
        $this->clubs->each(fn (Club $club) => $this->referee($club));
        $this->schedule->configure($this->staff, $this->event, ['referees' => 1]);
        $this->start();
        $this->referees->complete($this->staff, $this->event);
        $first = $this->next();
        $this->calls->call($this->staff, $first);
        $order = fn (): array => $this->schedule->contests($this->event)->whereRelation('draw', 'id', $draw->id)->orderBy('tatami')->orderBy('running_order')->pluck('id')->all();
        $before = $order();
        $referee = $first->referees()->sole()->id;

        $this->assertInvalid('schedule', fn () => $this->schedule->move($this->staff, $first, ['move' => 'down']));
        $this->assertInvalid('schedule', fn () => $this->schedule->move($this->staff, $this->next(), ['move' => 'up']));
        $this->assertInvalid('reason', fn () => $this->draws->withdraw($this->agent, $draw, 'Erreur'));
        $this->assertInvalid('tatamis', fn () => $this->schedule->configure($this->staff, $this->event, ['tatamis' => 1]));
        $day = "categories.{$this->category(73)}.day";
        $this->assertInvalid($day, fn () => $this->schedule->configure($this->staff, $this->event, ['categories' => [$this->category(73) => ['day' => '2027-03-15']]]));

        // Un combat venu de l'autre tatami ne passe pas avant celui déjà appelé.
        $other = $this->next(2);
        $this->schedule->move($this->staff, $other, ['tatami' => 1]);
        $this->assertSame(2, $other->refresh()->running_order);
        $this->schedule->move($this->staff, $other, ['tatami' => 2]);

        // Deux tirages arrivent : l'un le même jour, l'autre le lendemain.
        $before = $order();
        $this->draw(81, 3);
        $this->draw(90, 3);
        $this->schedule->configure($this->staff, $this->event, ['categories' => [$this->category(90) => ['day' => '2027-03-15']]]);
        $this->assertTrue($this->calls->isVisible($this->event->refresh()));
        $this->calls->call($this->staff, $this->next(2));
        $this->schedule->plan($this->staff, $this->event);
        $this->assertSame($before, $order());
        $this->assertSame(17, $this->schedule->contests($this->event)->whereNotNull('tatami')->count());
        foreach ([1, 2] as $tatami) {
            $last = $this->schedule->contests($this->event)->where('tatami', $tatami)->whereRelation('draw', 'id', $draw->id)->max('running_order');
            $new = $this->schedule->contests($this->event)->where('tatami', $tatami)->whereRelation('draw', 'event_category_id', $this->category(81))->min('running_order');
            $this->assertTrue($new === null || $new > $last);
        }
        $this->referees->complete($this->staff, $this->event->refresh(), restart: true);
        $this->assertSame($referee, $first->referees()->sole()->id);
    }

    public function test_the_order_is_public_only_when_it_is_ready(): void
    {
        $this->draw(73, 8);
        [$phone, $screen] = ["/calendrier/{$this->event->id}/passage", "/ecrans/{$this->event->id}/appel"];
        $this->get($phone)->assertOk()->assertSee('pas encore prêt')->assertDontSee('Judoka73');
        $this->get($screen)->assertOk()->assertSee('pas encore prêt');
        $this->get("/calendrier/{$this->event->id}")->assertDontSee('Ordre de passage');
        $this->start();
        $this->get($phone)->assertOk()->assertSee('Tatami 2')->assertSee('Judoka73')->assertSee('09:00')->assertSee('dimanche 14 mars');
        $this->get("/calendrier/{$this->event->id}")->assertSee('Ordre de passage');
        $this->get($screen)->assertOk()->assertSee('Préparez-vous')->assertSee('Pas encore commencé');
        $this->schedule->configure($this->staff, $this->event, ['rest' => 12]);
        $this->get($phone)->assertSee('pas encore prêt');
        $this->schedule->plan($this->staff, $this->event);
        app(EventService::class)->cancel($this->agent, $this->event->refresh(), 'Salle fermée');
        $this->get($screen)->assertSee('pas encore prêt');
        $this->get('/ecrans/'.Str::ulid().'/appel')->assertNotFound();
    }

    public function test_a_coach_sees_first_the_contests_of_their_club(): void
    {
        $this->draw(73, 8);
        $this->start();
        $club = $this->clubs[1];
        $coach = User::factory()->role(Role::Coach, $club->id)->create();
        $page = Livewire::actingAs($coach)->test(RunningOrder::class, ['event' => $this->event])->assertSet('club', $club->id)->assertSee("Combats à venir · {$club->name}");
        $contest = $this->schedule->contests($this->event)->whereRelation('white', 'club_id', $club->id)->orWhere(fn ($query) => $query->whereRelation('blue', 'club_id', $club->id))->orderBy('planned_at')->first();
        while (! $this->next($contest->tatami)->is($contest)) {
            $this->calls->call($this->staff, $this->next($contest->tatami));
        }
        $page->call('called')->assertSee('présentez-vous au tatami');
        $this->calls->call($this->staff, $contest);
        $page->call('called')->assertSee('Appelé')->set('club', '')->assertSee('Tatami 1')->assertSee('Tatami 2');
        Livewire::test(CallScreen::class, ['event' => $this->event])->assertSee('En cours')->assertSee('combat '.$contest->number)->set('only', '2')->assertDontSee('Tatami 1');
    }

    public function test_the_staff_calls_from_the_screen_and_the_api(): void
    {
        $this->draw(73, 8);
        $this->schedule->plan($this->staff, $this->event);
        Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])->assertSee('à appeler le jour prévu')->assertDontSee('Appeler le combat');
        $this->start();
        $first = $this->next();
        Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])->assertSee("Appeler le combat {$first->number}")->assertSeeHtml("callContest('{$first->id}')")
            ->call('callContest', $first->id)->assertHasNoErrors()->assertSee('En cours')->call('callContest', $first->id)->assertHasErrors('schedule')
            ->call('cancelCall', $first->id)->assertHasNoErrors()->assertSee('Aucun combat appelé');

        $url = "/api/v1/competitions/{$this->event->id}/schedule";
        auth()->forgetGuards();
        $this->postJson("/api/v1/contests/{$first->id}/call")->assertUnauthorized();
        Sanctum::actingAs(User::factory()->role(Role::Coach, $this->clubs[0]->id)->create());
        $this->postJson("/api/v1/contests/{$first->id}/call")->assertForbidden();
        Sanctum::actingAs($this->staff);
        $this->postJson("/api/v1/contests/{$first->id}/call")->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonPath('data.day', '2027-03-14')->assertJsonPath('data.tatamis.0.current.id', $first->id)->assertJsonPath('data.tatamis.1.current', null)
            ->assertJsonPath('data.tatamis.0.next.0.called_at', null);
        $this->deleteJson("/api/v1/contests/{$first->id}/call")->assertNoContent();
    }

    public function test_followers_are_told_once_when_the_contest_is_called(): void
    {
        $this->draw(73, 8);
        $this->start();
        [$first, $other] = [$this->next(1), $this->next(2)];
        [$both, $elsewhere, $blocked] = User::factory()->count(3)->role(Role::Buyer)->create()->all();
        $follows = app(FollowService::class);
        foreach ([$first->white->athlete, $first->blue->athlete] as $athlete) {
            $follows->follow($both, $athlete);
            $follows->follow($blocked, $athlete);
        }
        $follows->follow($elsewhere, $other->white->athlete);
        $blocked->forceFill(['status' => 'disabled'])->save();

        $this->calls->call($this->staff, $first);
        $this->assertSame([1, 0, 0], [$both->notifications()->count(), $elsewhere->notifications()->count(), $blocked->notifications()->count()]);
        $alert = $both->notifications()->sole();
        $this->assertSame(['Combat appelé au tatami 1', '/direct'], [$alert->data['title'], $alert->data['url']]);
        $this->assertStringContainsString($first->white->person_name.' contre '.$first->blue->person_name, $alert->data['body']);

        // Visible sur la page ouverte pendant trois minutes, sauf si on la ferme.
        Livewire::actingAs($elsewhere)->test(Alerts::class)->assertDontSee('Combat appelé');
        $page = Livewire::actingAs($both)->test(Alerts::class)->assertSee('Combat appelé au tatami 1');
        $page->call('close', $alert->id)->assertDontSee('Combat appelé');
        $alert->fresh()->markAsUnread();
        $page->call('$refresh')->assertSee('Combat appelé')->call('open', $alert->id)->assertRedirect('/direct');
        $alert->fresh()->markAsUnread();
        $this->travel(4)->minutes();
        Livewire::test(Alerts::class)->assertDontSee('Combat appelé');
    }
}
