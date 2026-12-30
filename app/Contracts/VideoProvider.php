<?php

namespace App\Contracts;

use App\Models\Event;
use App\Services\Media\StreamAccess;

/** Le service vidéo qui reçoit les caméras et diffuse en plusieurs qualités (VID-01, VID-02) : une classe par prestataire. */
interface VideoProvider
{
    public function name(): string;

    /** Prépare un direct et renvoie les adresses de la caméra et du public. */
    public function open(Event $event, int $tatami): StreamAccess;

    /** Coupe le direct : la clé d'envoi ne sert plus. */
    public function close(string $reference): void;
}
