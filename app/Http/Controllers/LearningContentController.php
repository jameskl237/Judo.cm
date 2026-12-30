<?php

namespace App\Http\Controllers;

use App\Models\LearningContent;
use App\Models\VideoUpload;
use App\Services\Academy\ContentFileService;
use App\Services\Academy\ContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Fichier d'un contenu technique : envoi par morceaux par son auteur, lecture par ceux qui voient le contenu (ACA-01, ACA-03). */
class LearningContentController extends Controller
{
    /** Des parties courtes : une vidéo en pause ne bloque pas le serveur. */
    private const PART_BYTES = 1_048_576;

    /** name et size du fichier. received : où commencer, ou reprendre. */
    public function store(Request $request, LearningContent $content, ContentFileService $files): JsonResponse
    {
        $upload = $files->start($request->user(), $content, $request->only(['name', 'size']));

        return response()->json(['data' => ['id' => $upload->id, 'received' => $upload->received(), 'chunk' => VideoUpload::CHUNK_BYTES]], 201);
    }

    /** Corps : les octets. offset : leur place dans le fichier. done : la page où continuer, une fois le fichier complet. */
    public function append(Request $request, VideoUpload $upload, ContentFileService $files): JsonResponse
    {
        ['offset' => $offset] = validator($request->query(), ['offset' => ['required', 'integer', 'min:0']])->validate();
        $done = $files->append($request->user(), $upload, (int) $offset, $request->getContent());

        return response()->json(['data' => ['received' => $done ? $upload->size : $upload->received(), 'video' => $done ? ['url' => route('academy.edit', $upload->learning_content_id)] : null]]);
    }

    public function show(Request $request, LearningContent $content, ContentService $contents): Response
    {
        abort_unless($content->file !== null && $contents->canSee($request->user(), $content) && is_file($content->path()), 404);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $content->isPublished() ? 'public, max-age=300' : 'private, no-store'];

        if (! preg_match('/^bytes=(\d+)-(\d*)$/', (string) $request->header('Range'), $range)) {
            return response()->file($content->path(), [...$headers, 'Content-Disposition' => 'inline; filename="'.Str::slug($content->title).'.'.pathinfo($content->file, PATHINFO_EXTENSION).'"']);
        }

        $size = filesize($content->path());
        $from = (int) $range[1];
        abort_if($from >= $size, 416, headers: ['Content-Range' => "bytes */$size"]);
        $to = min($from + self::PART_BYTES, $range[2] !== '' ? (int) $range[2] + 1 : $size, $size);

        return response((string) file_get_contents($content->path(), offset: $from, length: max(0, $to - $from)), 206, [
            ...$headers, 'Content-Type' => mime_content_type($content->path()), 'Accept-Ranges' => 'bytes', 'Content-Range' => "bytes $from-".($to - 1)."/$size",
        ]);
    }
}
