<?php

namespace App\Services\Identity;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCode
{
    /** Image SVG à insérer dans une page, sans l'en-tête XML. */
    public static function svg(string $content, int $size = 240): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 4), new SvgImageBackEnd)))->writeString($content, ecLevel: ErrorCorrectionLevel::M());

        return substr($svg, (int) strpos($svg, '<svg'));
    }
}
