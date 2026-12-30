<?php

namespace App\Services\Media;

/** L'extrait d'un enregistrement, tel que le service vidéo le donne. */
readonly class VideoClip
{
    public function __construct(public string $reference, public string $playbackUrl) {}
}
