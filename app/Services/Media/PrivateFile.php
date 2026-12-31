<?php

namespace App\Services\Media;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Réponse d'un fichier gardé hors du dossier public. Une vidéo part en parties courtes : en pause, elle ne bloque pas le serveur. */
class PrivateFile
{
    private const PART_BYTES = 1_048_576;

    /** @param string $name nom proposé à l'enregistrement, sans extension */
    public static function respond(Request $request, string $path, string $name, bool $public): Response
    {
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $public ? 'public, max-age=300' : 'private, no-store'];

        if (! preg_match('/^bytes=(\d+)-(\d*)$/', (string) $request->header('Range'), $range)) {
            return response()->file($path, [...$headers, 'Content-Disposition' => 'inline; filename="'.$name.'.'.pathinfo($path, PATHINFO_EXTENSION).'"']);
        }

        $size = filesize($path);
        $from = (int) $range[1];
        abort_if($from >= $size, 416, headers: ['Content-Range' => "bytes */$size"]);
        $to = min($from + self::PART_BYTES, $range[2] !== '' ? (int) $range[2] + 1 : $size, $size);

        return response((string) file_get_contents($path, offset: $from, length: max(0, $to - $from)), 206, [
            ...$headers, 'Content-Type' => mime_content_type($path), 'Accept-Ranges' => 'bytes', 'Content-Range' => "bytes $from-".($to - 1)."/$size",
        ]);
    }
}
