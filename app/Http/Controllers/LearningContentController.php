<?php

namespace App\Http\Controllers;

use App\Models\LearningContent;
use App\Models\VideoUpload;
use App\Services\Academy\ContentFileService;
use App\Services\Academy\ContentService;
use App\Services\Media\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Fichier d'un contenu technique : envoi par morceaux par son auteur, lecture par ceux qui voient le contenu (ACA-01, ACA-03). */
class LearningContentController extends Controller
{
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

        return PrivateFile::respond($request, $content->path(), Str::slug($content->title), $content->isPublished());
    }
}
