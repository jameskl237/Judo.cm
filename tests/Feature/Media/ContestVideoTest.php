<?php

namespace Tests\Feature\Media;

use App\Contracts\VideoProvider;
use App\Livewire\Media\Streams;
use App\Livewire\Media\Videos;
use App\Livewire\Media\VideoShow;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestVideo;
use App\Models\VideoRecording;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Media\ContestVideoService;
use App\Services\Media\VideoClip;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use RuntimeException;

/** Une vidéo par combat (VID-05 à VID-07). */
class ContestVideoTest extends MediaTestCase
{
    private function act(Contest $contest, string $type, ?string $side = null): void
    {
        app(DeskService::class)->act($this->staff, $contest, ['type' => $type, 'side' => $side], uniqid());
    }

    private function confirm(Contest $contest): void
    {
        $desk = app(DeskService::class);
        $desk->confirm($this->staff, $contest, $desk->show($this->staff, $contest)['sequence']);
    }

    /** Hajime maintenant, ippon de Blanc après 60 s, résultat validé 30 s plus tard. */
    private function fight(Contest $contest): void
    {
        app(CallService::class)->call($this->staff, $contest);
        $this->act($contest, 'hajime');
        $this->travel(60)->seconds();
        $this->act($contest, 'ippon', 'white');
        $this->travel(30)->seconds();
        $this->confirm($contest);
    }

    /** @return array{string, string} début et fin, heure UTC */
    private function times(ContestVideo $video): array
    {
        return [$video->starts_at->format('H:i:s'), $video->ends_at->format('H:i:s')];
    }

    private function filmed(): Contest
    {
        $contest = $this->contests()[0];
        $this->receive($this->streams->open($this->staff, $this->event, 1));
        $this->travelTo('2027-03-14 08:10');
        $this->fight($contest);

        return $contest;
    }

    public function test_each_filmed_contest_is_cut_at_the_desk_times(): void
    {
        $contest = $this->filmed();
        $this->artisan('videos:decouper')->expectsOutput('Vidéos découpées : 0');
        $this->travel(10)->seconds();
        $this->artisan('videos:decouper')->expectsOutput('Vidéos découpées : 1');
        $this->artisan('videos:decouper')->expectsOutput('Vidéos découpées : 0');
        $video = ContestVideo::sole();
        $this->assertTrue($video->contest->is($contest));
        $this->assertSame(['08:09:55', '08:11:10'], $this->times($video));
        $this->assertSame('1:15', $video->duration);
        $this->assertTrue(collect(app(Schedule::class)->events())->contains(fn ($event): bool => str_contains((string) $event->command, 'videos:decouper') && $event->expression === '* * * * *'));
    }

    public function test_the_video_ends_with_the_clock_when_no_action_ends_the_contest(): void
    {
        $contest = $this->contests()[0];
        $this->receive($this->streams->open($this->staff, $this->event, 1));
        $this->travelTo('2027-03-14 08:10');
        app(CallService::class)->call($this->staff, $contest);
        $this->act($contest, 'hajime');
        $this->act($contest, 'undo');
        $this->travel(60)->seconds();
        $this->act($contest, 'hajime');
        $this->act($contest, 'yuko', 'blue');
        // Quatre minutes de combat ; l'opérateur ne valide que bien plus tard.
        $this->travelTo('2027-03-14 08:25');
        $this->confirm($contest);
        $this->travel(1)->minutes();
        $this->assertSame(1, app(ContestVideoService::class)->cutPending());
        $this->assertSame(['08:10:55', '08:15:10'], $this->times(ContestVideo::sole()));
    }

    public function test_a_result_corrected_later_does_not_stretch_the_video(): void
    {
        $contest = $this->filmed();
        $this->travel(5)->minutes();
        app(DeskService::class)->reopen($this->staff, $contest, 'Erreur de saisie', 'cle');
        $this->assertSame(0, app(ContestVideoService::class)->cutPending());
        $this->confirm($contest);
        $this->travel(1)->minutes();
        $this->assertSame(1, app(ContestVideoService::class)->cutPending());
        $this->assertSame(['08:09:55', '08:11:10'], $this->times(ContestVideo::sole()));
    }

    public function test_a_camera_cut_keeps_the_longest_part(): void
    {
        $contest = $this->contests()[0];
        $stream = $this->streams->open($this->staff, $this->event, 1);
        $this->receive($stream);
        $this->travelTo('2027-03-14 08:10');
        app(CallService::class)->call($this->staff, $contest);
        $this->act($contest, 'hajime');
        $this->travel(10)->seconds();
        $this->receive($stream, false);
        $this->travel(10)->seconds();
        $this->receive($stream);
        $this->travel(40)->seconds();
        $this->act($contest, 'ippon', 'white');
        $this->travel(3)->seconds();
        // Le staff arrête le direct : l'enregistrement reste.
        $this->streams->close($this->staff, $stream);
        $this->confirm($contest);
        $this->travel(1)->minutes();
        $this->assertSame(1, app(ContestVideoService::class)->cutPending());
        $this->assertSame(['08:10:20', '08:11:03'], $this->times(ContestVideo::sole()));
        $this->assertSame(2, VideoRecording::whereNotNull('ended_at')->count());
    }

    public function test_contests_that_were_not_filmed_or_not_fought_have_no_video(): void
    {
        [$first, $second] = $this->contests();
        $this->travelTo('2027-03-14 08:10');
        $this->fight($first);
        // La caméra du tatami 2, et celle du tatami 1 après le premier combat.
        $this->receive($this->streams->open($this->staff, $this->event, 2));
        $this->receive($this->streams->open($this->staff, $this->event, 1));
        app(CallService::class)->call($this->staff, $second);
        $this->act($second, 'forfeit', 'blue');
        $this->confirm($second);
        $this->travel(5)->minutes();
        $this->assertSame(0, app(ContestVideoService::class)->cutPending());
    }

    public function test_a_failure_of_the_video_service_is_retried(): void
    {
        $this->filmed();
        $this->travel(1)->minutes();
        $this->app->bind(VideoProvider::class, fn () => new class extends FakeVideo
        {
            public function clip(VideoRecording $recording, CarbonImmutable $from, CarbonImmutable $to): VideoClip
            {
                throw new RuntimeException('Service vidéo indisponible');
            }
        });
        $this->assertSame(0, app(ContestVideoService::class)->cutPending());
        $this->app->bind(VideoProvider::class, FakeVideo::class);
        $this->assertSame(1, app(ContestVideoService::class)->cutPending());
    }

    public function test_staff_can_cut_without_waiting(): void
    {
        $this->filmed();
        $this->travel(1)->minutes();
        $this->assertThrows(fn () => app(ContestVideoService::class)->cutNow($this->agent, $this->event), AuthorizationException::class);
        Livewire::actingAs($this->staff)->test(Streams::class, ['event' => $this->event])->assertSee('Découper maintenant')
            ->call('cut')->assertSee('Vidéos découpées : 1')->assertDontSee('Découper maintenant')->assertSee('Voir les vidéos');
    }

    public function test_the_public_finds_videos_by_athlete_competition_and_category(): void
    {
        $contest = $this->filmed();
        $profile = "/judokas/{$contest->white->athlete_id}";
        $this->get($profile)->assertOk()->assertDontSee('Voir la vidéo');
        $this->get('/videos')->assertOk()->assertSee('Aucune vidéo pour le moment');
        $this->travel(1)->minutes();
        app(ContestVideoService::class)->cutPending();
        $video = ContestVideo::sole();
        [$link, $title] = ["/videos/{$video->id}", "{$contest->white->person_name} contre {$contest->blue->person_name}"];
        $other = Athlete::whereNotIn('id', [$contest->white->athlete_id, $contest->blue->athlete_id])->firstOrFail();

        foreach ([$profile, "/judokas/{$contest->blue->athlete_id}", "/calendrier/{$this->event->id}/resultats", '/videos'] as $page) {
            $this->get($page)->assertOk()->assertSee($link);
        }
        $this->get("/judokas/{$other->id}")->assertDontSee('Toutes ses vidéos');
        $this->get("/calendrier/{$this->event->id}")->assertSee('Vidéos des combats');
        $this->get($link)->assertOk()->assertSee($title)->assertSee('<video', false)->assertSee($profile)->assertSee('ippon');
        // Un dossier public du même nom cacherait la page au serveur web.
        $this->assertDirectoryDoesNotExist(public_path('videos'));

        Livewire::test(Videos::class)->set('search', $contest->blue->athlete->full_name)->assertViewHas('suggestions', fn ($rows) => $rows->pluck('label')->contains($contest->blue->athlete->full_name));
        Livewire::test(Videos::class)->set('search', $other->full_name)->assertViewHas('suggestions', fn ($rows) => $rows->isEmpty());
        Livewire::test(Videos::class)->set('search', $other->first_name)->assertDontSee($title)->set('search', $contest->blue->athlete->first_name)->assertSee($title)
            ->set('event', $this->event->id)->set('category', $contest->draw->event_category_id)->assertSee($title)->set('category', 'inconnue')->assertDontSee($title);
        foreach (['' => 1, "?athlete={$contest->blue->athlete_id}" => 1, "?athlete={$other->id}" => 0, "?competition={$this->event->id}&category={$contest->draw->event_category_id}" => 1, "?competition={$other->id}" => 0] as $query => $count) {
            $this->getJson("/api/v1/videos$query")->assertOk()->assertJsonCount($count, 'data');
        }
        $this->getJson("/api/v1$link")->assertOk()->assertJsonPath('data.contest.winner', 'white')->assertJsonPath('data.contest.white.athlete.name', $contest->white->person_name);

        // Une compétition annulée retire ses vidéos des pages publiques.
        $this->event->forceFill(['status' => 'cancelled'])->save();
        $this->get($link)->assertNotFound();
        $this->getJson('/api/v1/videos')->assertJsonCount(0, 'data');
    }

    private function published(): ContestVideo
    {
        $this->filmed();
        $this->travel(1)->minutes();
        app(ContestVideoService::class)->cutPending();

        return ContestVideo::sole();
    }

    public function test_the_federation_takes_a_video_down_at_once(): void
    {
        $video = $this->published();
        $link = "/videos/{$video->id}";
        $this->get($link)->assertSee('demander son retrait')->assertDontSee('Retirer cette vidéo');
        $this->actingAs($this->staff)->get($link)->assertDontSee('Retirer cette vidéo');
        Livewire::actingAs($this->staff)->test(VideoShow::class, ['video' => $video->id])->set('reason', 'Non autorisé')->call('withdraw')->assertForbidden();

        $page = Livewire::actingAs($this->agent)->test(VideoShow::class, ['video' => $video->id])->call('askWithdraw')->call('withdraw')->assertHasErrors('reason')
            ->set('reason', 'Demande du parent')->call('withdraw')->assertHasNoErrors()->assertSee('Motif : Demande du parent')->assertDontSee('<video', false);
        $log = AuditLog::where('action', 'video.retrait')->sole();
        $this->assertSame([$this->agent->id, 'Demande du parent'], [$log->actor_id, $log->details['raison']]);
        $this->actingAs($this->agent)->get('/videos?retirees=1')->assertSee($link)->assertSee('Demande du parent');

        // Le staff et le public ne trouvent plus rien, et le planificateur ne la découpe pas de nouveau.
        $this->travel(2)->minutes();
        $this->artisan('videos:decouper')->expectsOutput('Vidéos découpées : 0');
        foreach ([$this->staff, null] as $user) {
            $user ? $this->actingAs($user) : auth()->logout();
            $this->get($link)->assertNotFound();
            foreach (['/videos', '/videos?retirees=1', "/judokas/{$video->contest->white->athlete_id}", "/calendrier/{$this->event->id}/resultats"] as $url) {
                $this->get($url)->assertOk()->assertDontSee($link)->assertDontSee('Demande du parent');
            }
        }
        $this->getJson("/api/v1$link")->assertNotFound();
        $this->getJson('/api/v1/videos')->assertJsonCount(0, 'data');
        $this->assertNull($this->getJson("/api/v1/athletes/{$video->contest->white->athlete_id}/results")->json('data.contests.0.video_id'));

        Livewire::actingAs($this->agent)->test(VideoShow::class, ['video' => $video->id])->call('restore')->assertHasNoErrors()->assertSee('<video', false);
        $this->assertNotSame($video->provider_reference, $video->refresh()->provider_reference);
        $this->assertNull($video->withdrawal_reason);
        auth()->logout();
        $this->get($link)->assertOk();
    }

    public function test_a_video_is_hidden_even_when_the_video_service_is_down(): void
    {
        $video = $this->published();
        $this->app->bind(VideoProvider::class, fn () => new class extends FakeVideo
        {
            public function removeClip(string $reference): void
            {
                throw new RuntimeException('Service vidéo indisponible');
            }
        });
        Sanctum::actingAs($this->staff);
        $this->deleteJson("/api/v1/videos/{$video->id}", ['reason' => 'Essai'])->assertForbidden();
        Sanctum::actingAs($this->agent);
        $this->deleteJson("/api/v1/videos/{$video->id}")->assertUnprocessable();
        $this->deleteJson("/api/v1/videos/{$video->id}", ['reason' => 'Mineur'])->assertNoContent();
        $this->getJson('/api/v1/videos')->assertJsonCount(0, 'data');
        $this->assertNull($video->refresh()->clip_removed_at);

        $this->app->bind(VideoProvider::class, FakeVideo::class);
        $this->artisan('videos:decouper');
        $this->assertNotNull($video->refresh()->clip_removed_at);
    }
}
