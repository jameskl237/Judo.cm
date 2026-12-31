<?php

namespace App\Contracts;

use App\Models\Event;
use App\Models\VideoRecording;
use App\Models\VideoStream;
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

    /** Les directs dont l'image arrive en ce moment. @return list<string> références */
    public function receiving(): array;

    /** La caméra qui se présente a-t-elle la clé de ce direct ? */
    public function accepts(VideoStream $stream, string $user, string $password): bool;

    /** Accès de la caméra d'un téléphone ou d'un ordinateur, depuis le navigateur (WHIP). @return array{url: string, authorization: string} */
    public function browserCamera(VideoStream $stream): array;

    /** Complète une adresse gardée en base avec celle du serveur vidéo, vue d'ici. */
    public function address(string $stored): string;

    /** Découpe un extrait dans l'enregistrement d'un direct (VID-05), même si la caméra filme encore. */
    public function clip(VideoRecording $recording, CarbonImmutable $from, CarbonImmutable $to): VideoClip;

    /** Prend une vidéo filmée hors direct (VID-08). Le fichier reste à l'appelant. */
    public function store(string $path, string $extension): VideoClip;

    /** Efface un extrait ou une vidéo ajoutée (VID-10) : son adresse ne marche plus. L'enregistrement complet, jamais public, reste. Déjà effacé, rien ne change. */
    public function removeClip(string $reference): void;
}
