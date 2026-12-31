<?php

namespace Tests\Feature\Media;

use App\Enums\Role;
use App\Livewire\Media\Live;
use App\Livewire\Media\Streams;
use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\User;
use App\Models\VideoStream;
use App\Providers\AppServiceProvider;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Direct vidéo par tatami (VID-01 et VID-03). */
class LiveVideoTest extends MediaTestCase
{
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
        $page->assertSee($stream->stream_key)->assertSee($stream->address('rtmp_url'))->call('show', $stream->id)->assertDontSee($stream->stream_key);
        $this->receive($stream);
        $page->call('$refresh')->assertSee('En direct depuis')->call('close', $stream->id)->assertDontSee('En direct depuis');
        $this->assertSame(0, VideoStream::count());

        // Le direct d'un autre événement ne s'atteint pas depuis cette page.
        $other = $this->streams->open($this->admin, $this->competition(), 1);
        $page->call('close', $other->id)->assertNotFound();
        $this->assertModelExists($other);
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
        $contest = $this->contests()[0];
        app(CallService::class)->call($this->staff, $contest);
        foreach ([1, 2] as $tatami) {
            $this->receive($this->streams->open($this->staff, $this->event->refresh(), $tatami));
        }

        $this->travel(10)->seconds();
        Livewire::test(Live::class, ['event' => $this->event])->assertSee($contest->white->person_name)->assertSee($contest->blue->person_name)
            ->call('show', '2')->assertDontSee($contest->white->person_name)->assertSee('Aucun combat appelé sur ce tatami');
    }

    public function test_nothing_opens_without_a_video_server(): void
    {
        config(['services.video.provider' => null]);
        (new AppServiceProvider($this->app))->register();
        $this->assertThrows(fn () => $this->streams->open($this->staff, $this->event, 1), HttpException::class);
        $this->assertSame(0, VideoStream::count());
    }

    public function test_the_score_waits_for_the_picture(): void
    {
        [$first, $second] = $this->contests();
        $stream = $this->streams->open($this->staff, $this->event, 1);
        $this->streams->setDelay($this->staff, $stream, '10');
        $this->receive($stream);
        [$desk, $calls] = [app(DeskService::class), app(CallService::class)];
        $page = fn () => Livewire::test(Live::class, ['event' => $this->event]);
        $score = fn (string $query = '?retard=10'): array => $this->getJson("/tableau/combats/{$first->id}$query")->assertOk()->json('data');

        $calls->call($this->staff, $first);
        $page()->assertSee('Aucun combat appelé sur ce tatami')->assertDontSee('data-score', false);
        $this->travel(20)->seconds();
        $page()->assertSee('data-score', false)->assertSee($first->white->person_name);
        $desk->act($this->staff, $first, ['type' => 'hajime'], 'a');
        $this->travel(15)->seconds();
        $desk->act($this->staff, $first, ['type' => 'ippon', 'side' => 'white'], 'b');
        $this->travel(4)->seconds();
        $desk->confirm($this->staff, $first, 2);

        // La salle a vu l'ippon ; l'image, pas encore.
        $this->assertSame([1, 'finished'], [$score('')['white']['ippon'], $score('')['state']]);
        $late = $score();
        $this->assertSame([0, null, true, 9000, 'in_progress'], [$late['white']['ippon'], $late['end'], $late['running'], $late['clock_ms'], $late['state']]);
        $this->travel(7)->seconds();
        $this->assertSame([1, 'white', 15000], [$score()['white']['ippon'], $score()['end']['winner'], $score()['clock_ms']]);

        // Le combat suivant ne remplace pas le précédent avant que l'image le montre.
        $calls->call($this->staff, $second);
        $page()->assertViewHas('contest', fn (Contest $shown): bool => $shown->is($first));
        $this->travel(11)->seconds();
        $page()->assertViewHas('contest', fn (Contest $shown): bool => $shown->is($second));
        $this->getJson("/tableau/combats/{$first->id}?retard=61")->assertUnprocessable();
    }

    public function test_a_correction_shows_only_once_it_is_entered(): void
    {
        $contest = $this->contests()[0];
        $desk = app(DeskService::class);
        app(CallService::class)->call($this->staff, $contest);
        $desk->act($this->staff, $contest, ['type' => 'hajime'], 'a');
        $this->travel(5)->seconds();
        $desk->act($this->staff, $contest, ['type' => 'yuko', 'side' => 'white'], 'b');
        $desk->act($this->staff, $contest, ['type' => 'matte'], 'c');
        $this->travel(30)->seconds();
        $desk->correct($this->staff, $contest, ['target' => 2, 'decision' => 'waza_ari', 'side' => 'white'], 'd');
        $yuko = fn (int $delay): array => array_intersect_key($desk->watch($contest->refresh(), CarbonImmutable::now()->subSeconds($delay))['white'], ['yuko' => 0, 'waza_ari' => 0]);
        $this->assertEquals(['waza_ari' => 0, 'yuko' => 1], $yuko(10));
        $this->travel(10)->seconds();
        $this->assertEquals(['waza_ari' => 1, 'yuko' => 0], $yuko(10));
    }

    public function test_staff_sets_the_delay_of_each_camera(): void
    {
        $stream = $this->streams->open($this->staff, $this->event, 1);
        $this->assertSame(8, $stream->delay_seconds);
        $page = Livewire::actingAs($this->staff)->test(Streams::class, ['event' => $this->event]);
        foreach (['', '61', '-1', 'dix'] as $wrong) {
            $page->call('setDelay', $stream->id, $wrong)->assertHasErrors('delay');
        }
        $page->call('setDelay', $stream->id, '12')->assertHasNoErrors();
        $this->assertSame(12, $stream->refresh()->delay_seconds);
        $this->assertThrows(fn () => $this->streams->setDelay($this->agent, $stream, 5), AuthorizationException::class);
        $this->receive($stream);
        $this->getJson("/api/v1/competitions/{$this->event->id}/streams")->assertJsonPath('data.0.delay_seconds', 12);
    }
}
