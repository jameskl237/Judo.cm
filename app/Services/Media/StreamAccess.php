<?php

namespace App\Services\Media;

use SensitiveParameter;

/** Ce que le service vidéo donne pour un direct. */
readonly class StreamAccess
{
    public function __construct(
        public string $reference,
        public string $rtmpUrl,
        #[SensitiveParameter] public string $key,
        #[SensitiveParameter] public ?string $srtUrl,
        public string $playbackUrl,
    ) {}
}
