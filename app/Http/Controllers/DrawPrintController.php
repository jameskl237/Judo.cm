<?php

namespace App\Http\Controllers;

use App\Enums\DrawStatus;
use App\Http\Resources\DrawResource;
use App\Models\Draw;
use App\Models\Event;
use App\Services\Competition\DrawService;
use App\Services\Competition\DrawSheet;
use App\Services\Identity\QrCode;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Feuilles de tirage à l'en-tête de la fédération, pour une, plusieurs ou toutes les catégories. */
class DrawPrintController extends Controller
{
    public function __construct(private DrawSheet $sheet) {}

    /** Ouvert à tous : les tirages publiés. */
    public function public(Request $request, DrawService $draws, string $event): View
    {
        $event = Event::public()->findOrFail($event);

        return $this->sheets($request, $event, $draws->public($event));
    }

    /** Fédération : les brouillons aussi, marqués comme tels. */
    public function federation(Request $request, Event $event): View
    {
        return $this->sheets($request, $event, Draw::current()->where('event_id', $event->id));
    }

    /** @param Builder<Draw> $draws */
    private function sheets(Request $request, Event $event, Builder $draws): View
    {
        // Sans choix : toutes les catégories.
        $categories = $request->validate(['categories' => ['nullable', 'array', 'max:200'], 'categories.*' => ['string', 'max:26']])['categories'] ?? [];
        $draws = $draws->with(DrawResource::RELATIONS)->when($categories, fn (Builder $query) => $query->whereIn('event_category_id', $categories))
            ->get()->sortBy('category.position')->values();
        abort_if($draws->isEmpty(), 404);

        return view('competition.draws-print', [
            'event' => $event,
            'title' => __('Tirages - :title - :choice', ['title' => $event->title, 'choice' => $draws->count() === 1 ? $draws->first()->category->label : __(':count catégories', ['count' => $draws->count()])]),
            'sheets' => $draws->map(fn (Draw $draw): array => [
                'draw' => $draw, 'pages' => $this->sheet->pages($draw),
                'qrCode' => $draw->status === DrawStatus::Published ? QrCode::svg(route('calendar.draws', ['event' => $event, 'categorie' => $draw->event_category_id])) : null,
            ]),
        ]);
    }
}
