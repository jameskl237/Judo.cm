<?php

namespace App\Services\Media;

use App\Contracts\VideoProvider;
use App\Models\Event;
use Illuminate\Support\Str;

/**
 * Remplace le service vidéo tant que la fédération ne l'a pas choisi : une image de test à la place de la caméra.
 * Le domaine .invalid n'existe pas : une caméra réglée par erreur n'envoie rien à personne.
 */
class SimulatedVideo implements VideoProvider
{
    public const PLAYBACK = '/videos/direct-test.mp4';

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
}
