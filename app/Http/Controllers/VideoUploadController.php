<?php

namespace App\Http\Controllers;

use App\Models\Contest;
use App\Models\VideoUpload;
use App\Services\Media\VideoUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Envoi d'une vidéo par morceaux (VID-08), pour la page du staff et pour l'API. */
class VideoUploadController extends Controller
{
    public function __construct(private VideoUploadService $uploads) {}

    /** name et size du fichier. received : où commencer, ou reprendre. */
    public function store(Request $request, Contest $contest): JsonResponse
    {
        $upload = $this->uploads->start($request->user(), $contest, $request->only(['name', 'size']));

        return response()->json(['data' => ['id' => $upload->id, 'received' => $upload->received(), 'chunk' => VideoUploadService::CHUNK_BYTES]], 201);
    }

    /** Corps : les octets. offset : leur place dans le fichier. */
    public function append(Request $request, VideoUpload $upload): JsonResponse
    {
        ['offset' => $offset] = validator($request->query(), ['offset' => ['required', 'integer', 'min:0']])->validate();
        $video = $this->uploads->append($request->user(), $upload, (int) $offset, $request->getContent());

        return response()->json(['data' => $video
            ? ['received' => $upload->size, 'video' => ['id' => $video->id, 'url' => route('videos.show', $video)]]
            : ['received' => $upload->received(), 'video' => null]]);
    }
}
