<?php

namespace App\Http\Controllers;

use App\Enums\DrawStatus;
use App\Models\Contest;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Media\VideoStreamService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Actions du pupitre (CMP-10 à CMP-14), pour la page de la salle et pour l'API. */
class DeskController extends Controller
{
    public function __construct(private DeskService $desk) {}

    public function show(Request $request, Contest $contest): JsonResponse
    {
        return response()->json(['data' => $this->desk->show($request->user(), $contest)]);
    }

    /** Public : ce qu'affiche le tableau de la salle. Rien avant l'appel du combat. retard : secondes de retard de l'image du direct (VID-04). */
    public function watch(Request $request, string $contest, CallService $calls): JsonResponse
    {
        $delay = (int) ($request->validate(['retard' => ['nullable', 'integer', 'between:0,'.VideoStreamService::MAX_DELAY]])['retard'] ?? 0);
        $contest = Contest::whereNotNull('called_at')->whereRelation('draw', 'status', DrawStatus::Published)->findOrFail($contest);
        abort_unless($calls->isVisible($contest->draw->event), 404);

        return response()->json(['data' => $this->desk->watch($contest, $delay ? CarbonImmutable::now()->subSeconds($delay) : null)]);
    }

    /** type, side et sequence ; en-tête Idempotency-Key. */
    public function store(Request $request, Contest $contest): JsonResponse
    {
        return response()->json(['data' => $this->desk->act($request->user(), $contest, $request->only(['type', 'side', 'sequence']), $request->header('Idempotency-Key'))]);
    }

    /** target, decision, side et sequence ; en-tête Idempotency-Key. */
    public function correct(Request $request, Contest $contest): JsonResponse
    {
        return response()->json(['data' => $this->desk->correct($request->user(), $contest, $request->only(['target', 'decision', 'side', 'sequence']), $request->header('Idempotency-Key'))]);
    }

    /** reason, facultatif ; en-tête Idempotency-Key. */
    public function reopen(Request $request, Contest $contest): JsonResponse
    {
        return response()->json(['data' => $this->desk->reopen($request->user(), $contest, $request->string('reason')->value(), $request->header('Idempotency-Key'))]);
    }

    /** sequence : dernière action vue par l'opérateur. */
    public function confirm(Request $request, Contest $contest): JsonResponse
    {
        ['sequence' => $sequence] = $request->validate(['sequence' => ['required', 'integer']]);

        return response()->json(['data' => $this->desk->confirm($request->user(), $contest, (int) $sequence)]);
    }
}
