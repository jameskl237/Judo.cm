<?php

namespace App\Http\Controllers;

use App\Enums\EventType;
use App\Models\Event;
use App\Services\Competition\ResultsService;
use App\Services\Competition\ResultsSheet;
use App\Services\Identity\QrCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Feuilles de résultats et palmarès officiel, à l'en-tête de la fédération (CMP-21). */
class ResultsPrintController extends Controller
{
    public function __construct(private ResultsService $results, private ResultsSheet $sheet) {}

    /** Ouvert à tous : les catégories terminées. */
    public function public(Request $request, string $event): View
    {
        return $this->sheets($request, Event::public()->where('type', EventType::Competition)->findOrFail($event), provisional: false);
    }

    /** Fédération : les catégories pas encore terminées aussi, marquées « provisoire ». */
    public function federation(Request $request, Event $event): View
    {
        return $this->sheets($request, $event, provisional: true);
    }

    private function sheets(Request $request, Event $event, bool $provisional): View
    {
        $input = $request->validate(['categories' => ['nullable', 'array', 'max:200'], 'categories.*' => ['string', 'max:26'], 'delegations' => ['nullable', Rule::in(['regions', 'clubs'])]]);
        $clubs = ($input['delegations'] ?? null) === 'clubs';
        // Sans choix : toutes les catégories.
        $categories = $input['categories'] ?? [];
        $standings = $this->results->categories($event)
            ->filter(fn (array $row): bool => ($row['complete'] || ($provisional && $row['total'] > 0)) && ($categories === [] || in_array($row['draw']->event_category_id, $categories, true)))->values();
        abort_if($standings->isEmpty(), 404);

        return view('competition.results-print', [
            'event' => $event, 'clubs' => $clubs, 'complete' => $standings->every('complete'),
            'title' => __('Résultats - :title - :choice', ['title' => $event->title, 'choice' => $standings->count() === 1 ? $standings->first()['draw']->category->label : __(':count catégories', ['count' => $standings->count()])]),
            'pages' => $this->sheet->pages($standings, $clubs), 'table' => $this->sheet->delegations($standings, $clubs), 'qrCode' => QrCode::svg(route('calendar.results', $event)),
            'choices' => array_map(fn (string $value): string => $request->fullUrlWithQuery(['delegations' => $value]), ['regions' => 'regions', 'clubs' => 'clubs']),
        ]);
    }
}
