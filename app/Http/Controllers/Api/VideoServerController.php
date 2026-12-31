<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Media\VideoStreamService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Appels du serveur vidéo (mediamtx.yml), reconnus à VIDEO_SECRET. */
class VideoServerController extends Controller
{
    public function __construct(private VideoStreamService $streams) {}

    /** Une caméra veut envoyer son image : sa clé est-elle la bonne ? */
    public function authorizeCamera(Request $request): Response
    {
        $this->check($request);
        abort_unless($request->input('action') === 'publish'
            && $this->streams->accepts((string) $request->input('path'), (string) $request->input('user'), (string) $request->input('password')), 401);

        return response()->noContent();
    }

    public function signal(Request $request): Response
    {
        $this->check($request);
        $this->streams->signal('mediamtx', (string) $request->input('path'), $request->boolean('receiving'));

        return response()->noContent();
    }

    private function check(Request $request): void
    {
        $secret = (string) config('services.video.secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->query('secret')), 403);
    }
}
