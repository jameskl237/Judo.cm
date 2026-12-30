<?php

namespace Tests\Feature\Media;

use App\Contracts\VideoProvider;
use App\Livewire\Media\VideoShow;
use App\Models\AuditLog;
use App\Models\Contest;
use App\Models\ContestVideo;
use App\Models\User;
use App\Models\VideoUpload;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Media\ContestVideoService;
use App\Services\Media\SimulatedVideo;
use App\Services\Media\VideoClip;
use App\Services\Media\VideoUploadService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use RuntimeException;

/** Vidéo filmée hors direct (VID-08). */
class VideoUploadTest extends MediaTestCase
{
    private Contest $contest;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->file = file_get_contents(public_path('images/direct-test.mp4'));
        $this->contest = $this->contests()[0];
        app(CallService::class)->call($this->staff, $this->contest);
        $desk = app(DeskService::class);
        $desk->act($this->staff, $this->contest, ['type' => 'hajime'], 'a');
        $desk->confirm($this->staff, $this->contest, $desk->act($this->staff, $this->contest, ['type' => 'ippon', 'side' => 'white'], 'b')['sequence']);
    }

    private function start(User $user, ?int $size = null): TestResponse
    {
        return $this->actingAs($user)->postJson("/combats/{$this->contest->id}/video", ['name' => 'combat.mp4', 'size' => $size ?? strlen($this->file)]);
    }

    private function send(string $id, int $offset, string $bytes): TestResponse
    {
        return $this->call('POST', "/videos/envois/$id?offset=$offset", server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $bytes);
    }

    private function upload(): ContestVideo
    {
        $this->send($this->start($this->staff)->assertCreated()->json('data.id'), 0, $this->file)->assertOk();

        return ContestVideo::sole();
    }

    public function test_a_video_arrives_in_pieces_and_goes_online(): void
    {
        $page = "/evenements/{$this->event->id}/videos/ajouter";
        $this->actingAs($this->staff)->get($page)->assertOk()->assertSee($this->contest->white->person_name);
        $this->actingAs($this->agent)->get($page)->assertForbidden();
        $this->get("/calendrier/{$this->event->id}")->assertDontSee($page);

        $id = $this->start($this->staff)->assertCreated()->assertJsonPath('data.received', 0)->json('data.id');
        [$first, $rest] = [substr($this->file, 0, 40_000), substr($this->file, 40_000)];
        $this->send($id, 0, $first)->assertOk()->assertJsonPath('data.received', 40_000)->assertJsonPath('data.video', null);
        // Réponse perdue : le même morceau renvoyé ne s'écrit pas deux fois ; un morceau trop loin non plus.
        $this->send($id, 0, $first)->assertJsonPath('data.received', 40_000);
        $this->send($id, 50_000, 'x')->assertJsonPath('data.received', 40_000);
        // Page fermée : le même fichier reprend.
        $this->start($this->staff)->assertJsonPath('data.id', $id)->assertJsonPath('data.received', 40_000);
        $url = $this->send($id, 40_000, $rest)->assertOk()->json('data.video.url');

        $video = ContestVideo::sole();
        $this->assertSame($this->file, Storage::disk('public')->get($video->provider_reference));
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, VideoUpload::count());
        $this->assertSame($this->staff->id, AuditLog::where('action', 'video.ajout')->sole()->actor_id);
        auth()->logout();
        $this->get($url)->assertOk()->assertSee($video->playback_url);
        $this->get('/videos')->assertSee($this->contest->white->person_name);
        $this->getJson('/api/v1/videos')->assertJsonPath('data.0.ends_at', null);
        $this->actingAs($this->staff)->get($page)->assertDontSee($this->contest->white->person_name);
        $this->start($this->staff)->assertJsonValidationErrors(['file' => 'déjà une vidéo']);
    }

    public function test_only_real_videos_of_a_reasonable_size_are_accepted(): void
    {
        $this->start($this->staff, VideoUploadService::MAX_BYTES + 1)->assertJsonValidationErrors('size');
        $script = '<?php echo 1;';
        $id = $this->start($this->staff, strlen($script))->json('data.id');
        $this->send($id, 0, $script.'suite')->assertUnprocessable();
        $this->send($id, 0, $script)->assertJsonValidationErrors(['file' => 'pas une vidéo']);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, ContestVideo::count());
    }

    public function test_only_its_author_continues_an_upload(): void
    {
        $this->start($this->agent)->assertForbidden();
        $id = $this->start($this->staff)->json('data.id');
        $this->actingAs($this->admin);
        $this->send($id, 0, 'x')->assertForbidden();
        // Désignation retirée pendant l'envoi.
        $this->staff->roleAssignments()->where('scope_id', $this->event->id)->delete();
        $this->actingAs($this->staff->refresh());
        $this->send($id, 0, 'x')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/contests/{$this->contest->id}/video", ['name' => 'a.mp4', 'size' => 10])->assertCreated();
    }

    public function test_the_file_waits_when_the_video_service_is_down(): void
    {
        $this->app->bind(VideoProvider::class, fn () => new class extends SimulatedVideo
        {
            public function store(string $path, string $extension): VideoClip
            {
                throw new RuntimeException('Service vidéo indisponible');
            }
        });
        $id = $this->start($this->staff)->json('data.id');
        $this->send($id, 0, $this->file)->assertServiceUnavailable();
        $this->app->bind(VideoProvider::class, SimulatedVideo::class);
        $this->start($this->staff)->assertJsonPath('data.received', strlen($this->file));
        $this->send($id, strlen($this->file), '')->assertOk()->assertJsonPath('data.video.id', ContestVideo::sole()->id);
    }

    public function test_abandoned_uploads_are_erased_after_a_day(): void
    {
        $this->send($this->start($this->staff)->json('data.id'), 0, 'début');
        $this->travel(23)->hours();
        $this->artisan('videos:decouper');
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->travel(2)->hours();
        $this->artisan('videos:decouper');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, VideoUpload::count());
    }

    public function test_a_withdrawn_upload_is_erased_and_only_the_federation_allows_another(): void
    {
        $video = $this->upload();
        app(ContestVideoService::class)->withdraw($this->agent, $video, 'Demande du parent');
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->start($this->staff)->assertJsonValidationErrors(['file' => 'retiré']);

        Livewire::actingAs($this->agent)->test(VideoShow::class, ['video' => $video->id])->assertSee('Permettre un nouvel ajout')->call('restore')->assertRedirect('/videos?retirees=1');
        $this->start($this->staff)->assertCreated();
    }
}
