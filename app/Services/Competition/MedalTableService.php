<?php

namespace App\Services\Competition;

use App\Enums\EventStatus;
use App\Models\Draw;
use App\Models\Event;
use App\Models\Season;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Clubs et régions classés par médailles sur une saison (ATH-07), avec le même calcul que le palmarès officiel :
 * or, argent, bronze, puis cinquièmes et septièmes places pour départager. La médaille reste au club de l'engagement.
 *
 * @phpstan-import-type Delegation from ResultsSheet
 */
class MedalTableService
{
    public function __construct(private ResultsService $results, private ResultsSheet $sheet) {}

    /** Seulement les délégations médaillées. @return Collection<int, Delegation> */
    public function table(?Season $season, bool $clubs): Collection
    {
        $standings = Draw::published()->with(['category', 'contests.white.club.region', 'contests.blue.club.region'])
            ->whereHas('event', fn (Builder $query) => $query->where('status', EventStatus::Published)->whereDate('starts_on', '<=', Event::today())
                ->when($season, fn (Builder $query) => $query->whereDate('starts_on', '>=', $season->starts_on->toDateString())->whereDate('starts_on', '<=', $season->ends_on->toDateString())))
            ->get()->toBase()->map($this->results->standing(...));

        return collect(array_merge([], ...$this->sheet->delegations($standings, $clubs)['pages']))
            ->filter(fn (array $row): bool => $row['counts'][1] + $row['counts'][2] + $row['counts'][3] > 0)->values();
    }

    /** Les saisons déjà commencées, la plus récente d'abord. @return Collection<int, Season> */
    public function seasons(): Collection
    {
        return Season::whereDate('starts_on', '<=', Event::today())->orderByDesc('starts_on')->get()->toBase();
    }
}
