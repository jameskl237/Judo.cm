<?php

namespace App\Enums;

enum ContentType: string
{
    case Video = 'video';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::Video => __('Vidéo'),
            self::Document => __('Document'),
        };
    }
}
