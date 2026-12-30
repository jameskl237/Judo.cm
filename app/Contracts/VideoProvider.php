<?php

namespace App\Contracts;

use App\Models\Event;
use App\Models\VideoRecording;
use App\Services\Media\StreamAccess;
use App\Services\Media\VideoClip;
use Carbon\CarbonImmutable;

/** Le service vidéo qui reçoit les caméras et diffuse en plusieurs qualités (VID-01, VID-02) : une classe par prestataire. */
interface VideoProvider
{
    public function name(): string;

    /** Prépare un direct et renvoie les adresses de la caméra et du public. */
    public function open(Event $event, int $tatami): StreamAccess;

    /** Coupe le direct : la clé d'envoi ne sert plus. */
    public function close(string $reference): void;

    /** Découpe un extrait dans l'enregistrement d'un direct (VID-05), même si la caméra filme encore. */
    public function clip(VideoRecording $recording, CarbonImmutable $from, CarbonImmutable $to): VideoClip;

    /** Efface un extrait (VID-10) : son adresse ne marche plus. L'enregistrement complet, jamais public, reste. Déjà effacé, rien ne change. */
    public function removeClip(string $reference): void;
}
