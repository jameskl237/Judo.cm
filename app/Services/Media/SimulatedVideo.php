<?php

namespace App\Services\Media;

use App\Contracts\VideoProvider;
use App\Models\Event;
use App\Models\VideoRecording;
use Carbon\CarbonImmutable;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Remplace le service vidéo tant que la fédération ne l'a pas choisi : une image de test à la place de la caméra.
 * Le domaine .invalid n'existe pas : une caméra réglée par erreur n'envoie rien à personne.
 */
class SimulatedVideo implements VideoProvider
{
    public const PLAYBACK = '/images/direct-test.mp4';

    public function name(): string
    {
        return 'simulated';
    }

    public function open(Event $event, int $tatami): StreamAccess
    {
        $key = Str::lower(Str::random(24));

        return new StreamAccess('SIM-'.Str::upper(Str::random(10)), 'rtmp://direct.invalid/judo', $key, "srt://direct.invalid:9000?streamid={$key}", self::PLAYBACK);
    }

    public function close(string $reference): void {}

    public function clip(VideoRecording $recording, CarbonImmutable $from, CarbonImmutable $to): VideoClip
    {
        return new VideoClip('SIM-'.Str::upper(Str::random(10)), self::PLAYBACK);
    }

    /** La vraie vidéo, gardée sur le poste de développement. */
    public function store(string $path, string $extension): VideoClip
    {
        $file = Storage::disk('public')->putFileAs('videos', new File($path), Str::ulid().'.'.$extension) ?: throw new RuntimeException('Vidéo non enregistrée.');

        return new VideoClip($file, "/storage/{$file}");
    }

    public function removeClip(string $reference): void
    {
        if (Str::startsWith($reference, 'videos/')) {
            Storage::disk('public')->delete($reference);
        }
    }
}
