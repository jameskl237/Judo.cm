<?php

namespace App\Http\Controllers;

use App\Models\Diploma;
use App\Models\ExamGrade;
use App\Services\Academy\DiplomaService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Diplômes de DAN en A4, à l'en-tête de la fédération (ACA-09). */
class DiplomaController extends Controller
{
    public function __construct(private DiplomaService $diplomas) {}

    public function show(Request $request, string $diploma): View
    {
        return $this->print($this->diplomas->visibleTo($request->user())->whereKey($diploma)->get());
    }

    /** Tous ceux d'un DAN du passage, pour la remise. */
    public function all(Request $request, ExamGrade $exam): View
    {
        return $this->print($this->diplomas->visibleTo($request->user())->whereRelation('candidate', 'exam_grade_id', $exam->id)->orderBy('number')->get());
    }

    /** Page publique ouverte en scannant le QR code. */
    public function verify(Request $request, string $diploma): Response
    {
        $found = $this->diplomas->verify($request, $diploma);

        return response()->view('academy.diploma-verify', ['diploma' => $found], $found ? 200 : 404);
    }

    /** @param Collection<int, Diploma> $diplomas */
    private function print(Collection $diplomas): View
    {
        abort_if($diplomas->isEmpty(), 404);

        return view('academy.diploma-print', ['diplomas' => $diplomas, 'service' => $this->diplomas]);
    }
}
