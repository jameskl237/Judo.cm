<?php

namespace App\Http\Controllers;

use App\Models\Licence;
use App\Services\Athletes\AthleteService;
use App\Services\Federation\LicenceCard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LicenceCardController extends Controller
{
    public function __construct(private LicenceCard $cards) {}

    /** Route signée : le lien n'est donné qu'au club et à la fédération. */
    public function show(Licence $licence, AthleteService $athletes): View
    {
        abort_if($licence->number === null, 404);

        return view('licences.card', [
            'licence' => $licence, 'qrCode' => $this->cards->qrCode($licence),
            'ageCategory' => $licence->athlete ? $athletes->ageCategory($licence->athlete)?->name : null,
        ]);
    }

    /** Page publique ouverte en scannant le QR code. */
    public function verify(Request $request, string $licence): Response
    {
        $found = $this->cards->verify($request, $licence);

        return response()->view('licences.verify', ['licence' => $found], $found ? 200 : 404);
    }
}
