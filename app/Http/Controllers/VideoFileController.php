<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Vidéos des combats, envoyées par parties : « php artisan serve » n'envoie que des fichiers entiers,
 * et le navigateur ne pourrait pas aller à un moment précis (VID-11).
 */
class VideoFileController extends Controller
{
    /** Des parties courtes : une vidéo en pause ne bloque pas le serveur. */
    private const PART_BYTES = 1_048_576;

    public function __invoke(Request $request, string $name): Response
    {
        $file = Storage::disk('public')->path("videos/{$name}");
        abort_unless(is_file($file), 404);

        $size = filesize($file);
        preg_match('/^bytes=(\d+)-(\d*)$/', (string) $request->header('Range'), $range);
        $from = (int) ($range[1] ?? 0);
        abort_if($from >= $size, 416, headers: ['Content-Range' => "bytes */$size"]);
        $to = min($from + self::PART_BYTES, ($range[2] ?? '') !== '' ? (int) $range[2] + 1 : $size, $size);
        $part = (string) file_get_contents($file, offset: $from, length: max(0, $to - $from));

        return response($part, 206, ['Content-Type' => mime_content_type($file), 'Accept-Ranges' => 'bytes', 'Content-Range' => "bytes $from-".($to - 1)."/$size"]);
    }
}
