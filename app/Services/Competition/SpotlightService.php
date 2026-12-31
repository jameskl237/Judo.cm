<?php

namespace App\Services\Competition;

use App\Enums\ContestState;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Ce que le visiteur voit d'abord : les compétitions du jour et le combat à la une. Rien n'est inventé quand rien ne se joue. */
class SpotlightService
{
    public function __construct(private ResultsService $results, private DeskService $desk) {}

    /** Les compétitions qui se jouent aujourd'hui. @return Collection<int, Event> */
    public function today(): Collection
    {
        return $this->competitions()->upcoming()->whereDate('starts_on', '<=', Event::today())->with('region')->orderBy('starts_on')->orderBy('id')->get();
    }

    /** Les prochaines compétitions, pas encore commencées. @return Collection<int, Event> */
    public function next(int $limit = 3): Collection
    {
        return $this->competitions()->whereDate('starts_on', '>', Event::today())->with('region')->orderBy('starts_on')->orderBy('id')->limit($limit)->get();
    }

    /** Les dernières compétitions terminées qui ont des résultats. @return Collection<int, Event> */
    public function recent(int $limit = 3): Collection
    {
        return $this->competitions()->where('ends_on', '<', Event::today())->with('region')
            ->whereIn('id', Draw::published()->whereIn('id', Contest::whereNotNull('called_at')->select('draw_id'))->select('event_id'))
            ->orderByDesc('starts_on')->orderBy('id')->limit($limit)->get();
    }

    /**
     * Un combat en cours, d'abord celui qui se joue ; sinon le dernier résultat validé.
     *
     * @return array{contest: Contest, state: array<string, mixed>, event: Event, live: bool}|null
     */
    public function contest(): ?array
    {
        $live = $this->today()->flatMap(fn (Event $event) => $this->results->live($event));
        $contest = $live->firstWhere('state', ContestState::InProgress) ?? $live->first() ?? $this->last();

        return $contest === null ? null : [
            'contest' => $contest, 'state' => $this->desk->watch($contest), 'event' => $contest->draw->event, 'live' => $contest->state !== ContestState::Finished,
        ];
    }

    private function last(): ?Contest
    {
        return Contest::whereNotNull('number')->whereNotNull('called_at')->where('state', ContestState::Finished)
            ->whereIn('draw_id', Draw::published()->whereIn('event_id', $this->competitions()->select('id'))->select('id'))
            ->with(['draw.category', 'draw.event', 'white.athlete', 'white.club.region', 'blue.athlete', 'blue.club.region'])
            ->latest('finished_at')->latest('id')->first();
    }

    /** @return Builder<Event> */
    private function competitions(): Builder
    {
        return Event::public()->where('type', EventType::Competition)->where('status', EventStatus::Published);
    }
}
