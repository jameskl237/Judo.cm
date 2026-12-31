<?php

namespace Tests\Feature\Media;

use App\Contracts\VideoProvider;
use App\Livewire\Media\Camera;
use App\Livewire\Media\Streams;
use App\Models\VideoRecording;
use App\Models\VideoStream;
use App\Services\Media\MediaServer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;

/** Vraies caméras : téléphone, ordinateur ou encodeur, vus du serveur vidéo (VID-01). */
class CameraTest extends MediaTestCase
{
    private const AUTH = '/api/v1/video-server/auth?secret=essai';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.video.secret' => 'essai']);
        Http::preventStrayRequests();
    }

    /** @return array{action: string, path: string, user: string, password: string} */
    private function camera(VideoStream $stream): array
    {
        parse_str(Str::after($stream->stream_key, '?'), $access);

        return ['action' => 'publish', 'path' => $stream->provider_reference, 'user' => $access['user'], 'password' => $access['pass']];
    }

    public function test_only_the_key_of_the_mat_lets_a_camera_in(): void
    {
        [$first, $second] = [$this->streams->open($this->staff, $this->event, 1), $this->streams->open($this->staff, $this->event, 2)];
        $right = $this->camera($first);
        $this->postJson(self::AUTH, $right)->assertNoContent();

        foreach ([['password' => 'faux'], ['password' => ''], ['path' => $second->provider_reference], ['path' => 'inconnu'], ['action' => 'api']] as $wrong) {
            $this->postJson(self::AUTH, [...$right, ...$wrong])->assertUnauthorized();
        }
        $this->streams->close($this->staff, $first);
        $this->postJson(self::AUTH, $right)->assertUnauthorized();
        $this->travelTo('2027-03-16 09:00');
        $this->postJson(self::AUTH, $this->camera($second))->assertUnauthorized();
    }

    public function test_only_the_video_server_signals_a_picture(): void
    {
        $stream = $this->streams->open($this->staff, $this->event, 1);
        $signal = fn (string $secret, int $receiving) => $this->post("/api/v1/video-server/signal?secret=$secret", ['path' => $stream->provider_reference, 'receiving' => $receiving]);
        $signal('faux', 1)->assertForbidden();
        $this->assertNull($stream->refresh()->live_since);
        $signal('essai', 1)->assertNoContent();
        $this->assertNotNull($stream->refresh()->live_since);
        $signal('essai', 0)->assertNoContent();
        $this->assertNull($stream->refresh()->live_since);

        config(['services.video.secret' => null]);
        $signal('', 1)->assertForbidden();
    }

    public function test_the_staff_films_with_a_phone(): void
    {
        $page = "/evenements/{$this->event->id}/direct/1/camera";
        $this->get($page)->assertRedirect('/connexion');
        $this->actingAs($this->agent)->get($page)->assertForbidden();
        Livewire::actingAs($this->agent)->test(Camera::class, ['event' => $this->event, 'tatami' => 1])->assertForbidden();
        $this->actingAs($this->staff)->get("/evenements/{$this->event->id}/direct")->assertSee($page);
        $this->get($page)->assertOk()->assertSee('Allumer la caméra');
        $this->assertSame(0, VideoStream::count());

        Livewire::test(Camera::class, ['event' => $this->event, 'tatami' => 1])->call('start')->assertHasNoErrors()->assertReturned(function (array $access): bool {
            $camera = $this->camera($stream = VideoStream::sole());

            return $access === ['url' => "http://localhost:8889/{$stream->provider_reference}/whip", 'authorization' => 'Basic '.base64_encode("{$camera['user']}:{$camera['password']}")];
        });
        Livewire::test(Camera::class, ['event' => $this->event, 'tatami' => 9])->call('start')->assertHasErrors('stream');
        // Une deuxième caméra ne coupe pas la première.
        $this->receive(VideoStream::sole());
        Livewire::test(Camera::class, ['event' => $this->event, 'tatami' => 1])->call('start')->assertHasErrors('stream');
    }

    public function test_the_page_catches_up_with_the_video_server(): void
    {
        $stream = $this->streams->open($this->staff, $this->event, 1);
        $this->app->bind(VideoProvider::class, MediaServer::class);
        Http::fake(['*/v3/paths/list*' => Http::sequence()->push(['items' => [['name' => $stream->provider_reference, 'online' => true]]])->push(['items' => []])->pushStatus(500)]);

        $page = Livewire::actingAs($this->staff)->test(Streams::class, ['event' => $this->event])->assertSee('En direct depuis')->assertDontSee('ne répond pas');
        $page->call('$refresh')->assertSee('En attente de la caméra');
        $page->call('$refresh')->assertSee('Le serveur vidéo ne répond pas');
    }

    public function test_a_contest_is_cut_from_the_recording(): void
    {
        Storage::fake('public');
        $recording = (new VideoRecording)->forceFill(['provider_reference' => 'tatami1']);
        $from = CarbonImmutable::parse('2027-03-14 08:10:00.250');
        Http::fakeSequence()->push('extrait')->push('')->pushStatus(404);

        $clip = (new MediaServer)->clip($recording, $from, $from->addSeconds(75));
        Http::assertSent(fn (Request $request): bool => $request['path'] === 'tatami1' && $request['start'] === '2027-03-14T08:10:00.250+00:00' && (float) $request['duration'] === 75.0);
        $this->assertSame('extrait', $this->get($clip->playbackUrl)->assertStatus(206)->getContent());
        (new MediaServer)->removeClip($clip->reference);
        $this->get($clip->playbackUrl)->assertNotFound();

        // Un extrait vide ou absent sera redemandé, jamais publié.
        $this->assertThrows(fn () => (new MediaServer)->clip($recording, $from, $from->addSeconds(75)), RuntimeException::class);
        $this->assertThrows(fn () => (new MediaServer)->clip($recording, $from, $from->addSeconds(75)), RequestException::class);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_stopping_a_live_stream_cuts_the_camera(): void
    {
        Http::fake(['*/paths/get/tatami1' => Http::response(['source' => ['type' => 'webRTCSession', 'id' => 'abc']]), '*/paths/get/vide' => Http::response([], 404), '*/webrtcsessions/kick/abc' => Http::response()]);
        (new MediaServer)->close('vide');
        (new MediaServer)->close('tatami1');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/webrtcsessions/kick/abc'));
        Http::assertSentCount(3);
    }
}
