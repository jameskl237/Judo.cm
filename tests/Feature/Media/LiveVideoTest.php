<?php

namespace Tests\Feature\Media;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Livewire\Media\Live;
use App\Livewire\Media\Streams;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Region;
use App\Models\User;
use App\Models\VideoStream;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\CallService;
use App\Services\Competition\DrawService;
use App\Services\Competition\ScheduleService;
use App\Services\Events\EventService;
use App\Services\Media\VideoStreamService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Direct vidéo par tatami (VID-01 et VID-03). */
class LiveVideoTest extends TestCase
{
    use RefreshDatabase;

    private VideoStreamService $streams;

    private User $agent;

    private User $staff;

    private User $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-03-01 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->streams = app(VideoStreamService::class);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create();
        $this->admin = User::factory()->role(Role::Administrator)->create();
        $this->event = $this->competition();
        $this->staff->roleAssignments()->create(['role' => 'technical_staff', 'scope_type' => 'event', 'scope_id' => $this->event->id]);
        $this->travelTo('2027-03-13 09:00');
    }

    private function competition(): Event
    {
        $events = app(EventService::class);

        return $events->publish($this->agent, $events->create($this->agent, [
            'type' => 'competition', 'title' => 'Championnat national', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-14', 'entry_deadline' => '2027-03-05',
            'categories' => WeightCategory::where(['sex' => 'M', 'limit_kg' => 73])->whereRelation('ageCategory', 'name', 'Seniors')->pluck('id')->all(),
        ]));
    }

    private function receive(VideoStream $stream, bool $receiving = true): void
    {
        $this->streams->signal($stream->provider, $stream->provider_reference, $receiving);
    }

    private function refused(callable $action): bool
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return array_key_exists('stream', $e->errors());
        }

        return false;
    }

    public function test_each_mat_has_its_own_secret_key(): void
    {
        $first = $this->streams->open($this->staff, $this->event, 1);
        $second = $this->streams->open($this->admin, $this->event, 2);
        $this->assertNotSame($first->stream_key, $second->stream_key);
        // Un double clic ne change pas la clé déjà réglée dans la caméra.
        $this->assertSame($first->stream_key, $this->streams->open($this->staff, $this->event, 1)->stream_key);
        $this->assertStringNotContainsString($first->stream_key, json_encode(DB::table('video_streams')->get()));
        $this->assertArrayNotHasKey('stream_key', $first->toArray());
        $this->assertStringNotContainsString($first->stream_key, AuditLog::all()->toJson());

        $this->streams->close($this->staff, $first);
        $this->assertNotSame($first->stream_key, $this->streams->open($this->staff, $this->event, 1)->stream_key);
        $this->assertTrue($this->refused(fn () => $this->streams->open($this->staff, $this->event, 3)));
        $this->travelTo('2027-03-16 09:00');
        $this->streams->close($this->staff, $second);
        $this->assertTrue($this->refused(fn () => $this->streams->open($this->staff, $this->event, 2)));
    }

    public function test_only_the_assigned_staff_and_the_administrator_manage_the_cameras(): void
    {
        $stream = $this->streams->open($this->staff, $this->event, 1);
        $page = "/evenements/{$this->event->id}/direct";
        $this->get($page)->assertRedirect('/connexion');
        $this->actingAs($this->staff)->get($page)->assertOk()->assertSee('En attente de la caméra')->assertDontSee($stream->stream_key);
        $this->get("/evenements/{$this->event->id}/combats")->assertSee($page);
        $this->actingAs($this->agent)->get("/evenements/{$this->event->id}/combats")->assertOk()->assertDontSee($page);

        foreach ([Role::TechnicalStaff, Role::President, Role::FederationAgent, Role::ClubManager, Role::Referee] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->get($page)->assertForbidden();
            foreach ([fn () => $this->streams->open($user, $this->event, 2), fn () => $this->streams->close($user, $stream)] as $action) {
                $this->assertThrows($action, AuthorizationException::class);
            }
        }
    }

    public function test_staff_prepares_and_stops_a_live_stream(): void
    {
        $page = Livewire::actingAs($this->staff)->test(Streams::class, ['event' => $this->event])->assertSee('Pas de direct')->call('open', 1)->assertHasNoErrors();
        $stream = VideoStream::sole();
        $page->assertSee($stream->stream_key)->assertSee($stream->rtmp_url)->call('show', $stream->id)->assertDontSee($stream->stream_key)
            ->call('simulate', $stream->id, true)->assertSee('En direct depuis')->call('close', $stream->id)->assertDontSee('En direct depuis');
        $this->assertSame(0, VideoStream::count());

        // Le direct d'un autre événement ne s'atteint pas depuis cette page.
        $other = $this->streams->open($this->admin, $this->competition(), 1);
        $page->call('simulate', $other->id, true)->assertNotFound();
        $this->assertNull($other->refresh()->live_since);
    }

    public function test_the_public_sees_only_mats_that_are_filmed(): void
    {
        [$page, $api, $show] = ["/calendrier/{$this->event->id}/direct", "/api/v1/competitions/{$this->event->id}/streams", "/calendrier/{$this->event->id}"];
        [$first, $second] = [$this->streams->open($this->staff, $this->event, 1), $this->streams->open($this->staff, $this->event, 2)];
        $this->get($page)->assertOk()->assertSee('Aucun tatami n’est filmé')->assertDontSee('<video', false);
        $this->get($show)->assertDontSee('Regarder le direct');
        $this->getJson($api)->assertOk()->assertExactJson(['data' => []]);

        $this->receive($second);
        $since = $second->refresh()->live_since;
        $this->travel(5)->minutes();
        $this->receive($second);
        $this->assertTrue($since->equalTo($second->refresh()->live_since));
        $this->get($show)->assertSee('Regarder le direct');
        $this->get($page)->assertSee('<video', false)->assertSee('Direct du tatami 2')->assertDontSee($second->stream_key);
        $this->assertStringNotContainsString($second->stream_key, $this->getJson($api)->assertJsonCount(1, 'data')->assertJsonPath('data.0.tatami', 2)->getContent());

        $this->receive($first);
        $viewer = Livewire::test(Live::class, ['event' => $this->event])->assertSee('Direct du tatami 1')->call('show', '2')->assertSee('Direct du tatami 2');
        // La caméra choisie coupe : la page ne change pas de tatami à la place du spectateur.
        $this->receive($second, false);
        $viewer->call('$refresh')->assertSee('Le direct du tatami 2 est interrompu')->assertDontSee('<video', false);
        $viewer->call('show', '99')->assertSee('Direct du tatami 1');

        $this->travelTo('2027-03-15 09:00');
        $this->get($page)->assertDontSee('<video', false);
        $this->getJson($api)->assertExactJson(['data' => []]);
    }

    public function test_the_score_of_the_chosen_mat_is_next_to_the_picture(): void
    {
        $club = Club::factory()->create();
        $category = $this->event->categories()->where('is_over', false)->first()->id;
        foreach (range(1, 4) as $n) {
            $entry = (new Entry)->forceFill([
                'event_id' => $this->event->id, 'event_category_id' => $category, 'club_id' => $club->id, 'function' => 'athlete', 'video_consented_at' => now(), 'status' => EntryStatus::Validated,
                'athlete_id' => Athlete::factory()->create(['club_id' => $club->id, 'sex' => 'M', 'last_name' => 'Judoka', 'first_name' => "N$n"])->id,
            ]);
            $entry->save();
            (new WeighIn)->forceFill(['entry_id' => $entry->id, 'event_category_id' => $category, 'weighed_by_id' => $this->agent->id, 'weight_kg' => 72, 'decision' => 'compliant'])->save();
        }
        [$draws, $schedule] = [app(DrawService::class), app(ScheduleService::class)];
        $draws->publish($this->agent, $draws->generate($this->agent, $this->event, $category));
        $schedule->plan($this->staff, $this->event);
        $this->travelTo('2027-03-14 08:00');
        $contest = $schedule->contests($this->event)->where('tatami', 1)->orderBy('running_order')->firstOrFail();
        app(CallService::class)->call($this->staff, $contest);
        foreach ([1, 2] as $tatami) {
            $this->receive($this->streams->open($this->staff, $this->event->refresh(), $tatami));
        }

        Livewire::test(Live::class, ['event' => $this->event])->assertSee($contest->white->person_name)->assertSee($contest->blue->person_name)
            ->call('show', '2')->assertDontSee($contest->white->person_name)->assertSee('Aucun combat appelé sur ce tatami');
    }

    public function test_the_test_picture_never_reaches_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        Livewire::actingAs($this->staff)->test(Streams::class, ['event' => $this->event])->call('open', 1)->assertStatus(503);
        $this->assertSame(0, VideoStream::count());
    }
}
