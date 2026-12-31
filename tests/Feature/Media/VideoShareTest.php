<?php

namespace Tests\Feature\Media;

use App\Models\ContestVideo;
use App\Services\Media\ContestVideoService;
use App\Services\Media\MediaServer;
use Illuminate\Support\Facades\Storage;

/** Lien vers un combat ou un moment précis (VID-11). Le saut au moment choisi se fait dans resources/js/share.js. */
class VideoShareTest extends MediaTestCase
{
    public function test_a_video_is_shared_until_it_is_withdrawn(): void
    {
        $video = (new ContestVideo)->forceFill([
            'contest_id' => $this->contests()[0]->id, 'provider' => 'mediamtx', 'provider_reference' => 'videos/essai.mp4', 'playback_url' => '/videos/fichiers/essai.mp4', 'starts_at' => now(), 'ends_at' => now()->addMinutes(4),
        ]);
        $video->save();
        $page = route('videos.show', $video);

        foreach (['', '?t=83', '?t=abc'] as $moment) {
            $this->get($page.$moment)->assertOk()->assertSee('Copier le lien')->assertSee('x-data="share(', false);
        }
        $this->getJson("/api/v1/videos/{$video->id}")->assertJsonPath('data.page_url', $page);

        app(ContestVideoService::class)->withdraw($this->agent, $video, 'Demande du parent');
        $this->get("$page?t=83")->assertNotFound();
        $this->actingAs($this->agent)->get($page)->assertOk()->assertDontSee('Copier le lien');
    }

    public function test_a_video_is_sent_in_parts(): void
    {
        Storage::fake('public');
        $file = file_get_contents(__DIR__.'/direct-test.mp4');
        $url = (new MediaServer)->store(__DIR__.'/direct-test.mp4', 'mp4')->playbackUrl;

        $this->assertSame(substr($file, 100, 100), $this->get($url, ['Range' => 'bytes=100-199'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 100-199/'.strlen($file))->getContent());
        $this->assertSame($file, $this->get($url, ['Range' => 'bytes=0-'])->assertStatus(206)->getContent());
        $this->get($url, ['Range' => 'bytes=999999999-'])->assertStatus(416);
        $this->get('/videos/fichiers/../.env')->assertNotFound();
        $this->get('/videos/fichiers/inconnu.mp4')->assertNotFound();
    }
}
