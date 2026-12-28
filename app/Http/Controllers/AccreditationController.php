<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\Events\AccreditationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AccreditationController extends Controller
{
    public function __construct(private AccreditationService $accreditations) {}

    /** Quatre badges A6 par feuille A4. */
    public function print(Request $request, Event $event): View
    {
        $keys = explode(',', $request->string('badges')->toString());

        return view('events.badges-print', ['event' => $event, 'badges' => $this->accreditations->print($request->user(), $event, $keys), 'accreditations' => $this->accreditations]);
    }

    /** Page publique ouverte en scannant le QR code. */
    public function verify(Request $request, string $badge): Response
    {
        $found = $this->accreditations->verify($request, $badge);

        return response()->view('events.badge-verify', ['badge' => $found], $found ? 200 : 404);
    }
}
