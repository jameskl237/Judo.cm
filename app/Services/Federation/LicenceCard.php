<?php

namespace App\Services\Federation;

use App\Models\Licence;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** Licence numérique et son QR code vérifiable (ADM-08). */
class LicenceCard
{
    /** Adresse contenue dans le QR code. La signature couvre le chemin seul : elle ne dépend pas du domaine. */
    public function verificationUrl(Licence $licence): string
    {
        return url(URL::signedRoute('licences.verify', ['licence' => $licence->id], absolute: false));
    }

    /** Null si l'adresse a été fabriquée ou modifiée. L'état de la licence se lit ensuite en base. */
    public function verify(Request $request, string $licenceId): ?Licence
    {
        return $request->hasValidSignature(absolute: false)
            ? Licence::with(['season', 'club.region', 'athlete.grade', 'athlete.weightCategory', 'user'])->whereNotNull('number')->find($licenceId)
            : null;
    }

    public function qrCode(Licence $licence): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd)))
            ->writeString($this->verificationUrl($licence), ecLevel: ErrorCorrectionLevel::M());

        // Sans l'en-tête XML, pour l'insérer dans la page.
        return substr($svg, (int) strpos($svg, '<svg'));
    }
}
