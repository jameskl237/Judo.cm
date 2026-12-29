<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Livewire\Competition\Contests;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Region;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\DrawService;
use App\Services\Competition\ScheduleService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Organisation des combats (CMP-06, CMP-07) et impression des tirages. */
class ContestScheduleTest extends TestCase
{
    use RefreshDatabase;

    private DrawService $draws;

    private ScheduleService $schedule;

    private User $agent;

    private User $staff;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-03-01 12:00');
        $this->seed(ReferenceDataSeeder::class);
        [$this->draws, $this->schedule] = [app(DrawService::class), app(ScheduleService::class)];
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create();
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

    private function draw(int $limit, int $count, bool $publish = true): Draw
    {
        $club = Club::factory()->create();
        foreach (range(1, $count) as $n) {
            $entry = (new Entry)->forceFill([
                'event_id' => $this->event->id, 'event_category_id' => $this->category($limit), 'club_id' => $club->id, 'function' => 'athlete', 'video_consented_at' => now(), 'status' => EntryStatus::Validated,
                'athlete_id' => Athlete::factory()->create(['club_id' => $club->id, 'sex' => 'M', 'last_name' => "Judoka$limit", 'first_name' => 'N'.Athlete::count()])->id,
            ]);
            $entry->save();
            (new WeighIn)->forceFill(['entry_id' => $entry->id, 'event_category_id' => $entry->event_category_id, 'weighed_by_id' => $this->agent->id, 'weight_kg' => $limit - 1, 'decision' => 'compliant'])->save();
        }
        $draw = $this->draws->generate($this->agent, $this->event, $this->category($limit));

        return $publish ? $this->draws->publish($this->agent, $draw) : $draw;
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

    public function test_the_staff_configures_and_only_known_values_are_accepted(): void
    {
        $this->assertSame(ScheduleService::DEFAULTS, $this->schedule->settings($this->event));
        $event = $this->schedule->configure($this->staff, $this->event, ['tatamis' => '3', 'starts_at' => '08:30', 'categories' => [$this->category(73) => ['minutes' => '3', 'day' => '2027-03-15']]]);
        $this->assertSame([3, '08:30', 10], [$this->schedule->settings($event)['tatamis'], $event->contest_settings['starts_at'], $event->contest_settings['rest']]);
        $category = $event->categories()->find($this->category(73));
        $this->assertSame([3, '2027-03-15'], [$this->schedule->minutes($event, $category), $this->schedule->day($event, $category)]);
        // Rien de nouveau : rien dans le journal.
        $this->schedule->configure($this->staff, $event, ['tatamis' => 3]);
        $this->assertSame(1, AuditLog::where('action', 'combats.reglages')->count());

        foreach ([['tatamis' => 0], ['tatamis' => 13], ['referees' => 4], ['starts_at' => '25:00'], ['minutes' => 0], ['rest' => 90], ['pause' => -1]] as $input) {
            $this->assertInvalid(array_key_first($input), fn () => $this->schedule->configure($this->staff, $event, $input));
        }
        $id = $this->category(73);
        $this->assertInvalid("categories.$id.day", fn () => $this->schedule->configure($this->staff, $event, ['categories' => [$id => ['day' => '2027-03-16']]]));
        $this->assertInvalid('categories', fn () => $this->schedule->configure($this->staff, $event, ['categories' => ['inconnue' => ['minutes' => 3]]]));
    }

    public function test_published_draws_are_planned_by_tatami_day_and_time(): void
    {
        $this->assertInvalid('schedule', fn () => $this->schedule->plan($this->staff, $this->event));
        $this->draw(73, 8);
        $this->draw(81, 4);
        $draft = $this->draw(90, 3, publish: false);
        $this->schedule->configure($this->staff, $this->event, ['categories' => [$this->category(81) => ['day' => '2027-03-15']]]);
        $event = $this->schedule->plan($this->staff, $this->event);

        $this->assertNotNull($event->contests_planned_at);
        $planned = $this->schedule->contests($event)->get();
        $this->assertCount(17, $planned);
        $this->assertSame([1, 2], $planned->pluck('tatami')->unique()->sort()->values()->all());
        // 9 h à Douala.
        $this->assertSame(['2027-03-14 08:00', '2027-03-15 08:00'], $planned->groupBy('draw_id')->map(fn ($rows) => $rows->min('planned_at')->format('Y-m-d H:i'))->sort()->values()->all());
        $this->assertSame(0, Contest::where('draw_id', $draft->id)->whereNotNull('tatami')->count());
        $this->assertSame([$this->category(90)], $this->schedule->missing($event)->modelKeys());
        $this->assertTrue($this->draws->verify(Draw::published()->first()));
    }

    public function test_a_changed_draw_date_or_setting_makes_the_plan_outdated(): void
    {
        $draw = $this->draw(73, 6);
        $planned = fn (): bool => $this->event->refresh()->contests_planned_at !== null;
        $this->schedule->plan($this->staff, $this->event);
        $this->schedule->configure($this->staff, $this->event, ['referees' => 1]);
        $this->assertTrue($planned());
        $this->schedule->configure($this->staff, $this->event, ['rest' => 12]);
        $this->assertFalse($planned());
        $contest = $this->schedule->contests($this->event)->first();
        $this->assertInvalid('schedule', fn () => $this->schedule->move($this->staff, $contest, ['move' => 'up']));

        $this->schedule->plan($this->staff, $this->event);
        $this->draw(81, 3);
        $this->assertFalse($planned());
        $this->schedule->plan($this->staff, $this->event);
        $this->draws->withdraw($this->agent, $draw, 'Erreur');
        $this->assertFalse($planned());
        $this->assertSame(3, $this->schedule->contests($this->event)->count());
        $this->schedule->plan($this->staff, $this->event);
        app(EventService::class)->update($this->agent, $this->event, ['city' => 'Douala']);
        $this->assertTrue($planned());
        app(EventService::class)->update($this->agent, $this->event, ['ends_on' => '2027-03-16']);
        $this->assertFalse($planned());
    }

    public function test_contests_are_moved_by_hand_but_never_before_what_they_depend_on(): void
    {
        $this->draw(73, 8);
        $this->schedule->plan($this->staff, $this->event);
        $queue = fn (int $tatami): array => $this->schedule->contests($this->event)->where('tatami', $tatami)->orderBy('running_order')->pluck('number')->all();
        [$first, $second] = $queue(1);
        $contest = fn (int $number): Contest => $this->schedule->contests($this->event)->where('number', $number)->sole();

        $this->schedule->move($this->staff, $contest($second), ['move' => 'up']);
        $this->assertSame([$second, $first], array_slice($queue(1), 0, 2));
        $this->assertLessThan($contest($first)->planned_at, $contest($second)->planned_at);
        $this->assertInvalid('schedule', fn () => $this->schedule->move($this->staff, $contest($second), ['move' => 'up']));

        $this->schedule->move($this->staff, $contest($second), ['tatami' => 2]);
        $this->assertContains($second, $queue(2));
        $this->assertSame(range(1, count($queue(2))), $this->schedule->contests($this->event)->where('tatami', 2)->orderBy('running_order')->pluck('running_order')->all());

        $final = $contest(11);
        $this->assertInvalid('schedule', function () use ($final) {
            for ($i = 0; $i < 11; $i++) {
                $this->schedule->move($this->staff, $final, ['move' => 'up']);
            }
        });
        $this->assertGreaterThanOrEqual($contest(8)->planned_at->addMinutes(14), $contest(11)->planned_at);
        $this->assertInvalid('tatami', fn () => $this->schedule->move($this->staff, $final, ['tatami' => 3]));
        $this->assertInvalid('move', fn () => $this->schedule->move($this->staff, $final, []));
        $this->assertGreaterThanOrEqual(2, AuditLog::where('action', 'combats.deplacement')->count());
    }

    public function test_a_day_that_goes_past_midnight_is_refused(): void
    {
        $this->draw(73, 8);
        $this->schedule->configure($this->staff, $this->event, ['starts_at' => '23:30']);
        $this->assertInvalid('schedule', fn () => $this->schedule->plan($this->staff, $this->event));
        $this->assertSame(0, Contest::whereNotNull('tatami')->count());
    }

    public function test_the_screen_configures_plans_and_moves(): void
    {
        $this->actingAs($this->staff)->get('/mes-designations')->assertSee("/evenements/{$this->event->id}/combats");
        Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])->assertSee('publier les tirages')->assertDontSee('Répartir les combats');
        $this->draw(73, 8);
        $this->draw(81, 3);
        $page = Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])
            ->assertSee('14 combats à répartir')->set('settings.tatamis', '50')->call('save')->assertHasErrors('tatamis')
            ->set('settings.tatamis', '2')->set("rows.{$this->category(81)}.day", '2027-03-15')->set("rows.{$this->category(81)}.minutes", '3')->call('save')->assertHasNoErrors()
            ->call('plan')->assertHasNoErrors()->assertSee('09:00')->assertSee('Tatami 2')->assertSee('Quarts de finale')->assertSee('Judoka73');
        $contest = $this->schedule->contests($this->event)->where(['tatami' => 1, 'running_order' => 2])->first();
        $page->call('move', $contest->id, 'up')->assertHasNoErrors()->assertSee('Les heures sont recalculées')
            ->call('move', $contest->id, '2')->assertHasNoErrors()
            ->call('showDay', '2027-03-15')->assertSee('Judoka81')->assertDontSee('Judoka73')
            ->set('settings.rest', '15')->call('save')->assertSee('plus à jour');
        $this->travelTo('2027-03-20 09:00');
        $page->call('plan')->assertHasErrors('schedule');
        Livewire::actingAs($this->staff)->test(Contests::class, ['event' => $this->event])->assertSee('ses combats ne changent plus');
    }

    public function test_the_api_is_open_to_the_designated_staff(): void
    {
        $this->draw(73, 5);
        $url = "/api/v1/competitions/{$this->event->id}";
        $this->postJson("$url/schedule")->assertUnauthorized();
        Sanctum::actingAs(User::factory()->role(Role::TechnicalStaff)->create());
        $this->postJson("$url/schedule")->assertForbidden();
        Sanctum::actingAs($this->staff);
        $this->putJson("$url/contest-settings", ['tatamis' => 1])->assertOk()->assertJsonPath('data.settings.tatamis', 1)->assertJsonPath('data.planned_at', null);
        $contests = $this->postJson("$url/schedule")->assertOk()->assertJsonCount(10, 'data.contests')->json('data.contests');
        $this->patchJson("/api/v1/contests/{$contests[1]['id']}", ['move' => 'up'])->assertOk()->assertJsonPath('data.contests.0.id', $contests[1]['id']);
        $this->patchJson("/api/v1/contests/{$contests[9]['id']}", ['tatami' => 5])->assertUnprocessable();
    }

    public function test_draws_are_printed_for_one_several_or_all_categories(): void
    {
        $this->draw(73, 8);
        $this->draw(81, 3);
        $this->draw(90, 1, publish: false);
        $all = "/calendrier/{$this->event->id}/tirages/impression";
        $of = fn (int ...$limits): string => '?'.http_build_query(['categories' => array_map($this->category(...), $limits)]);

        $this->get($all)->assertOk()->assertSee('Fédération Camerounaise de Judo')->assertSee('page 2 sur 2')->assertSee('−73 kg')->assertSee('−81 kg')->assertDontSee('−90 kg')->assertDontSee('BROUILLON');
        $this->get($all.$of(81))->assertOk()->assertSee('page 1 sur 1')->assertDontSee('−73 kg')->assertSee('Tirages - Championnat national - Seniors · H −81 kg');
        $this->get($all.$of(73, 81))->assertOk()->assertSee('page 2 sur 2');
        $this->get($all.$of(90))->assertNotFound();
        $this->get("{$all}?categories=x")->assertRedirect();

        $federal = "/evenements/{$this->event->id}/tirages/impression";
        $this->get($federal)->assertRedirect('/connexion');
        $this->actingAs($this->staff)->get($federal)->assertForbidden();
        $this->actingAs($this->agent)->get($federal)->assertOk()->assertSee('page 3 sur 3');
        $this->get($federal.$of(90))->assertOk()->assertSee('BROUILLON')->assertSee('vainqueur sans combat');
        $this->draws->withdraw($this->agent, Draw::where('event_category_id', $this->category(73))->sole(), 'x');
        $this->get($all.$of(73))->assertNotFound();
    }

    public function test_every_judoka_appears_on_the_sheets_whatever_the_format(): void
    {
        foreach ([[2, null], [10, 'pool'], [9, 'groups'], [3, 'elimination'], [23, null], [40, null]] as [$count, $format]) {
            Entry::query()->update(['status' => EntryStatus::Withdrawn]);
            Draw::query()->delete();
            $this->draw(73, $count, publish: false);
            $draw = $this->draws->generate($this->agent, $this->event, $this->category(73), ['format' => $format]);
            $html = $this->actingAs($this->agent)->get("/evenements/{$this->event->id}/tirages/impression")->assertOk()->getContent();
            $this->assertSame($count, collect($draw->entrants)->filter(fn (array $row): bool => str_contains($html, '>JUDOKA73 '.Entry::find($row['entry_id'])->athlete->first_name.'<'))->count(), "$count $format");
            foreach ($draw->contests()->whereNotNull('number')->pluck('number') as $number) {
                $this->assertMatchesRegularExpression("/<text[^>]*>$number<\\/text>/", $html);
            }
        }
    }
}
