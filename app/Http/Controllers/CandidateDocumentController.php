<?php

namespace App\Http\Controllers;

use App\Models\Candidate;
use App\Models\CandidateDocument;
use App\Models\ExamItem;
use App\Models\VideoUpload;
use App\Services\Academy\CandidateFileService;
use App\Services\Academy\CandidateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pièces d'un dossier de DAN : données personnelles, lues par le candidat, son club, le staff technique et la fédération seulement. */
class CandidateDocumentController extends Controller
{
    /** name et size du fichier. received : où commencer, ou reprendre. */
    public function store(Request $request, Candidate $candidate, ExamItem $item, CandidateFileService $files): JsonResponse
    {
        $upload = $files->start($request->user(), $candidate, $item, $request->only(['name', 'size']));

        return response()->json(['data' => ['id' => $upload->id, 'received' => $upload->received(), 'chunk' => VideoUpload::CHUNK_BYTES]], 201);
    }

    /** Corps : les octets. offset : leur place dans le fichier. */
    public function append(Request $request, VideoUpload $upload, CandidateFileService $files): JsonResponse
    {
        ['offset' => $offset] = validator($request->query(), ['offset' => ['required', 'integer', 'min:0']])->validate();
        $done = $files->append($request->user(), $upload, (int) $offset, $request->getContent());

        return response()->json(['data' => ['received' => $done ? $upload->size : $upload->received(), 'video' => $done ? ['url' => route('dan.candidate', $upload->candidate_id)] : null]]);
    }

    public function show(Request $request, CandidateDocument $document, CandidateService $candidates): BinaryFileResponse
    {
        abort_unless($candidates->visibleTo($request->user())->whereKey($document->candidate_id)->exists() && Storage::disk('local')->exists($document->file), 404);

        return response()->file(Storage::disk('local')->path($document->file), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
