<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\VideoUpload;
use App\Services\Academy\ExamVideoService;
use App\Services\Media\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Vidéos d'un passage de DAN : envoi par morceaux par le staff, lecture par ceux qui voient la vidéo (ACA-08). */
class ExamVideoController extends Controller
{
    public function __construct(private ExamVideoService $videos) {}

    /** name et size du fichier. received : où commencer, ou reprendre. */
    public function store(Request $request, Event $event, string $target): JsonResponse
    {
        $upload = $this->videos->start($request->user(), $event, $target, $request->only(['name', 'size']));

        return response()->json(['data' => ['id' => $upload->id, 'received' => $upload->received(), 'chunk' => VideoUpload::CHUNK_BYTES]], 201);
    }

    /** Corps : les octets. offset : leur place dans le fichier. */
    public function append(Request $request, VideoUpload $upload): JsonResponse
    {
        ['offset' => $offset] = validator($request->query(), ['offset' => ['required', 'integer', 'min:0']])->validate();
        $done = $this->videos->append($request->user(), $upload, (int) $offset, $request->getContent());

        return response()->json(['data' => ['received' => $done ? $upload->size : $upload->received(), 'video' => $done ? ['url' => route('dan.videos', $upload->event_id)] : null]]);
    }

    public function show(Request $request, string $video): Response
    {
        $video = $this->videos->visibleTo($request->user())->findOrFail($video);
        abort_unless(is_file($video->path()), 404);

        return PrivateFile::respond($request, $video->path(), 'passage-de-dan', public: $video->candidate === null || $video->candidate->diploma !== null);
    }
}
