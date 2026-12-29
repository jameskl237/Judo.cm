<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Livewire\Competition\Contests;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Contest;
use App\Models\ContestReferee;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Licence;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\DrawService;
use App\Services\Competition\RefereeService;
use App\Services\Competition\ScheduleService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Arbitres des combats (CMP-08). */
class RefereeTest extends TestCase
{
    use RefreshDatabase;

    private DrawService $draws;

    private RefereeService $referees;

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

    public function test_referees_are_assigned_outside_the_clubs_of_the_fighters(): void
    {
        $this->draw(73, 8);
        $this->assertInvalid('referees', fn () => $this->referees->complete($this->staff, $this->event));
        $this->schedule->plan($this->staff, $this->event);
        $this->assertInvalid('referees', fn () => $this->referees->complete($this->staff, $this->event));
        $this->clubs->each(fn (Club $club) => [$this->referee($club), $this->referee($club), $this->referee($club)]);
        $this->referee($this->clubs[0], designated: false);

        $this->assertSame(0, $this->referees->complete($this->staff, $this->event));
        $this->assertSame(33, ContestReferee::count());
        $this->assertSame(12, ContestReferee::distinct()->count('user_id'));
        foreach (Contest::with(['white', 'blue', 'referees'])->whereNotNull('white_entry_id')->whereNotNull('blue_entry_id')->get() as $contest) {
            foreach ($contest->referees as $place) {
                $this->assertNotContains(Licence::where('user_id', $place->user_id)->sole()->club_id, [$contest->white->club_id, $contest->blue->club_id]);
            }
        }
        $this->assertSame([], $this->referees->overview($this->event)['problems']);
        $this->assertSame(1, AuditLog::where('action', 'combats.arbitres')->count());
    }

    public function test_every_link_with_a_club_counts(): void
    {
        $this->draw(73, 2);
        $this->schedule->configure($this->staff, $this->event, ['referees' => 1]);
        $this->schedule->plan($this->staff, $this->event);
        // Les deux combattants viennent des clubs 1 et 2.
        $coach = $this->referee();
        $coach->roleAssignments()->create(['role' => 'coach', 'scope_type' => 'club', 'scope_id' => $this->clubs[1]->id]);
        $athlete = $this->referee();
        Athlete::factory()->create(['club_id' => $this->clubs[2]->id])->forceFill(['user_id' => $athlete->id])->save();
        $entered = $this->referee();
        (new Entry)->forceFill(['event_id' => $this->event->id, 'club_id' => $this->clubs[1]->id, 'user_id' => $entered->id, 'function' => 'referee', 'status' => EntryStatus::Validated, 'video_consented_at' => now()])->save();
        $contest = $this->schedule->contests($this->event)->sole();
        foreach ([$coach, $athlete, $entered, $this->referee($this->clubs[2])] as $user) {
            $this->assertInvalid('referees', fn () => $this->referees->assign($this->staff, $contest, ['position' => 1, 'user_id' => $user->id]));
        }
        $this->assertSame(1, $this->referees->complete($this->staff, $this->event));

        $unknown = $this->referee();
        $this->assertSame([], $this->referees->overview($this->event)['clubs'][$unknown->id]);
        $this->assertSame(0, $this->referees->complete($this->staff, $this->event));
        $this->assertSame($unknown->id, ContestReferee::sole()->user_id);
    }

    public function test_a_place_is_chosen_by_hand_within_the_rules(): void
    {
        $this->draw(73, 8);
        $this->schedule->plan($this->staff, $this->event);
        [$a, $b] = [$this->referee(), $this->referee()];
        [$first, $second] = $this->schedule->contests($this->event)->where('running_order', 1)->orderBy('tatami')->get();
        $assign = fn (Contest $contest, int $position, ?string $user) => $this->referees->assign($this->staff, $contest, ['position' => $position, 'user_id' => $user]);

        $assign($first, 1, $a->id);
        $this->assertInvalid('referees', fn () => $assign($first, 2, $a->id));
        $this->assertInvalid('referees', fn () => $assign($second, 1, $a->id));
        $this->assertInvalid('referees', fn () => $assign($second, 1, $this->referee(designated: false)->id));
        $this->assertInvalid('position', fn () => $assign($second, 4, $b->id));
        $assign($first, 1, $b->id);
        $assign($first, 2, $a->id);
        $this->assertSame([1 => $b->id, 2 => $a->id], $first->referees()->pluck('user_id', 'position')->all());
        $assign($first, 1, null);
        $this->assertSame([2 => $a->id], $first->referees()->pluck('user_id', 'position')->all());

        // Le choix fait à la main est gardé quand on complète, pas quand on repart de zéro.
        $this->referees->complete($this->staff, $this->event);
        $this->assertSame($a->id, $first->referees()->where('position', 2)->sole()->user_id);
        $this->schedule->configure($this->staff, $this->event, ['referees' => 1]);
        $this->assertSame(0, ContestReferee::where('position', '>', 1)->count());
        $this->schedule->plan($this->staff, $this->event);
        $this->assertSame(0, ContestReferee::count());
    }

    public function test_problems_that_appear_later_are_reported_then_corrected(): void
    {
        $this->draw(73, 8);
        $this->schedule->configure($this->staff, $this->event, ['referees' => 1]);
        $this->schedule->plan($this->staff, $this->event);
        $users = $this->clubs->map(fn (Club $club) => $this->referee($club));
        $this->referees->complete($this->staff, $this->event);
        $problems = fn (): array => $this->referees->overview($this->event)['problems'];
        $final = $this->schedule->contests($this->event)->where('number', 11)->sole();
        $referee = $final->referees()->sole()->user_id;

        // Un finaliste est connu, du club de l'arbitre prévu.
        $clubId = Licence::where('user_id', $referee)->sole()->club_id;
        $final->forceFill(['white_entry_id' => Entry::where('club_id', $clubId)->first()->id])->save();
        $this->assertStringContainsString('est du club d\'un combattant', $problems()[$final->id][0]);
        $this->assertSame(0, $this->referees->complete($this->staff, $this->event));
        $this->assertSame([], $problems());

        $gone = ContestReferee::first()->user_id;
        User::find($gone)->roleAssignments()->where('scope_type', 'event')->delete();
        $this->assertNotSame([], $problems());
        $this->referees->complete($this->staff, $this->event);
        $this->assertSame([], $problems());
        $this->assertSame(0, ContestReferee::where('user_id', $gone)->count());
    }

    public function test_the_screen_assigns_referees(): void
    {
        $this->draw(73, 8);
        $page = Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])->call('plan')->assertSee('Aucun arbitre désigné');
        [$known, $unknown] = [$this->referee($this->clubs[3]), $this->referee()];
        $contest = $this->schedule->contests($this->event)->where(['tatami' => 1, 'running_order' => 1])->sole();
        $page->call('completeReferees')->assertHasNoErrors()->assertSee('places restent vides')->assertSee('Club inconnu')->assertSee($known->full_name)
            ->call('completeReferees', true)->assertHasNoErrors()
            ->call('askReferees', $contest->id)->assertSee('Arbitre central')->assertSee('Juge 2');
        $contest->referees()->delete();
        ContestReferee::query()->delete();
        $page->call('assign', 1, $unknown->id)->assertHasNoErrors()->assertSee("Arbitre : {$unknown->full_name}")->assertDontSee('plus désigné')
            ->call('assign', 2, $unknown->id)->assertHasErrors('referees')->call('assign', 1, '')->assertHasNoErrors();
        $this->assertSame(0, ContestReferee::count());
        $page->call('assign', 1, $unknown->id);
        $unknown->roleAssignments()->where('scope_type', 'event')->delete();
        $page->call('$refresh')->assertSee('n\'est plus désigné')->assertSee('· plus désigné');
        $this->actingAs($known)->get("/evenements/{$this->event->id}/combats")->assertForbidden();
    }

    public function test_the_api_assigns_referees(): void
    {
        $this->draw(73, 2);
        $this->schedule->configure($this->staff, $this->event, ['referees' => 1]);
        $this->schedule->plan($this->staff, $this->event);
        $user = $this->referee($this->clubs[3]);
        $url = "/api/v1/competitions/{$this->event->id}/referees";
        $this->postJson($url)->assertUnauthorized();
        Sanctum::actingAs($user);
        $this->postJson($url)->assertForbidden();
        Sanctum::actingAs($this->staff);
        $id = $this->postJson($url)->assertOk()->assertJsonPath('data.contests.0.referees.0.user_id', $user->id)->json('data.contests.0.id');
        $this->putJson("/api/v1/contests/$id/referees", ['position' => 1, 'user_id' => null])->assertOk()->assertJsonCount(0, 'data.contests.0.referees');
        $this->putJson("/api/v1/contests/$id/referees", ['position' => 1])->assertUnprocessable();
    }
}
