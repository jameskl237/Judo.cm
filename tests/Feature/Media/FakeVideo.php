<?php

namespace Tests\Feature\Media;

use App\Contracts\VideoProvider;
use App\Models\Event;
use App\Models\VideoRecording;
use App\Models\VideoStream;
use App\Services\Media\MediaServer;
use App\Services\Media\StreamAccess;
use App\Services\Media\VideoClip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Le serveur vidéo dans les tests : rien ne sort de la machine, et les caméras suivent MediaTestCase::receive(). */
class FakeVideo implements VideoProvider
{
    public function name(): string
    {
        return 'mediamtx';
    }

    public function open(Event $event, int $tatami): StreamAccess
    {
        return (new MediaServer)->open($event, $tatami);
    }

    public function close(string $reference): void {}

    public function receiving(): array
    {
        return VideoStream::whereNotNull('live_since')->pluck('provider_reference')->all();
    }

    public function accepts(VideoStream $stream, string $user, string $password): bool
    {
        return (new MediaServer)->accepts($stream, $user, $password);
    }

    public function browserCamera(VideoStream $stream): array
    {
        return (new MediaServer)->browserCamera($stream);
    }

    public function address(string $stored): string
    {
        return (new MediaServer)->address($stored);
    }

    public function clip(VideoRecording $recording, CarbonImmutable $from, CarbonImmutable $to): VideoClip
    {
        $name = Str::lower(Str::random(10)).'.mp4';

        return new VideoClip("videos/{$name}", "/videos/fichiers/{$name}");
    }

    public function store(string $path, string $extension): VideoClip
    {
        return (new MediaServer)->store($path, $extension);
    }

    public function removeClip(string $reference): void
    {
        (new MediaServer)->removeClip($reference);
    }
}
