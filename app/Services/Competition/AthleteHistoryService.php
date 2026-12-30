<?php

namespace App\Services\Competition;

use App\Enums\ContestState;
use App\Enums\EventStatus;
use App\Enums\WinReason;
use App\Models\Athlete;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Palmarès, combats (ATH-04) et statistiques (ATH-08) d'un athlète, déduits des combats validés comme les podiums :
 * chaque résultat y entre tout seul, et un résultat corrigé corrige aussi la fiche.
 *
 * @phpstan-type Line array{event: Event, draw: Draw, entry: Entry, place: ?int, complete: bool}
 * @phpstan-type Fight array{contest: Contest, opponent: Entry, won: ?bool}
 */
class AthleteHistoryService
{
    public function __construct(private ResultsService $results) {}

    /**
     * Ses compétitions commencées, de la plus récente à la plus ancienne.
     * Sans place : pas encore classé, ou non classé si la catégorie est terminée.
     *
     * @return Collection<int, Line>
     */
    public function competitions(Athlete $athlete): Collection
    {
        $entries = Entry::with(['athlete', 'club'])->where('athlete_id', $athlete->id)->get()->keyBy('id');
        $ids = $entries->modelKeys();

        return Draw::published()->with(['event', 'category', 'contests.white', 'contests.blue'])
            ->whereHas('event', fn (Builder $query) => $query->where('status', EventStatus::Published)->whereDate('starts_on', '<=', Event::today()))
            ->whereHas('contests', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereIn('white_entry_id', $ids)->orWhereIn('blue_entry_id', $ids)))
            ->get()->toBase()->map(function (Draw $draw) use ($entries): array {
                $standing = $this->results->standing($draw);
                $entry = $draw->contests->toBase()->flatMap(fn (Contest $contest): array => [$contest->white_entry_id, $contest->blue_entry_id])
                    ->filter()->map(fn (string $id): ?Entry => $entries->get($id))->filter()->first();

                return [
                    'event' => $draw->event, 'draw' => $draw, 'entry' => $entry, 'complete' => $standing['complete'],
                    'place' => collect($standing['places'])->first(fn (array $row): bool => $row['entry']->id === $entry->id)['place'] ?? null,
                ];
            })->sortByDesc(fn (array $line): string => $line['event']->starts_on->toDateString().$line['draw']->id)->values();
    }

    /** @param Collection<int, Line> $competitions @return array{1: int, 2: int, 3: int} or, argent, bronze */
    public static function medals(Collection $competitions): array
    {
        return [1 => $competitions->where('place', 1)->count(), 2 => $competitions->where('place', 2)->count(), 3 => $competitions->where('place', 3)->count()];
    }

    /** Ses derniers combats validés, sans les victoires sans adversaire. @return Collection<int, Fight> won est nul quand personne n'a gagné */
    public function contests(Athlete $athlete, int $limit = 10): Collection
    {
        $entries = Entry::where('athlete_id', $athlete->id)->pluck('id')->all();

        return $this->fought($entries)->with(['publicVideo', 'draw.event', 'draw.category', 'white.athlete', 'white.club.region', 'blue.athlete', 'blue.club.region'])
            ->latest('finished_at')->latest('id')->limit($limit)->get()->toBase()
            ->map(fn (Contest $contest): array => [
                'contest' => $contest, 'opponent' => in_array($contest->white_entry_id, $entries, true) ? $contest->blue : $contest->white,
                'won' => $contest->winner_entry_id === null ? null : in_array($contest->winner_entry_id, $entries, true),
            ]);
    }

    /**
     * Sur toute sa carrière. ippons : ses victoires par ippon ou deux waza-ari ; penalties : les shido et hansoku-make reçus.
     * Un combat sans vainqueur n'est ni gagné ni perdu.
     *
     * @return array{contests: int, wins: int, losses: int, ippons: int, penalties: int}
     */
    public function statistics(Athlete $athlete): array
    {
        $entries = Entry::where('athlete_id', $athlete->id)->pluck('id')->all();
        $contests = $this->fought($entries)->get(['id', 'white_entry_id', 'blue_entry_id', 'winner_entry_id', 'win_reason', 'result'])->toBase();
        $wins = $contests->whereIn('winner_entry_id', $entries);

        return [
            'contests' => $contests->count(), 'wins' => $wins->count(), 'losses' => $contests->whereNotNull('winner_entry_id')->count() - $wins->count(),
            'ippons' => $wins->whereIn('win_reason', [WinReason::Ippon, WinReason::TwoWazaAri])->count(),
            'penalties' => $contests->sum(function (Contest $contest) use ($entries): int {
                $side = $contest->result[in_array($contest->white_entry_id, $entries, true) ? 'white' : 'blue'] ?? [];

                return ($side['shido'] ?? 0) + ($side['hansoku_make'] ?? 0);
            }),
        ];
    }

    /** Combats validés, sans les victoires sans adversaire. @param list<string> $entries @return Builder<Contest> */
    private function fought(array $entries): Builder
    {
        return Contest::where('state', ContestState::Finished)->whereNotNull('called_at')
            ->where(fn (Builder $query) => $query->whereIn('white_entry_id', $entries)->orWhereIn('blue_entry_id', $entries))
            ->whereIn('draw_id', Draw::published()->whereRelation('event', 'status', EventStatus::Published)->select('id'));
    }
}
