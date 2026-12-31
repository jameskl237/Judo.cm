<?php

namespace App\Services\Competition;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\Sex;
use App\Models\Athlete;
use App\Models\CompetitionLevel;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Classement national, général ou par catégorie d'âge, de sexe et de poids (ATH-05), déduit des podiums et du barème (ATH-06).
 * Rien n'est stocké : un résultat corrigé ou un barème modifié change le classement aussitôt.
 *
 * @phpstan-type Result array{event: Event, category: EventCategory, place: int, points: int}
 * @phpstan-type Row array{rank: int, athlete: Athlete, points: int, medals: array{1: int, 2: int, 3: int}, results: list<Result>}
 */
class RankingService
{
    public function __construct(private ResultsService $results, private AccessService $access, private AuditLogger $audit) {}

    /** Catégories de poids des tranches d'âge classées. @return Collection<int, WeightCategory> */
    public function categories(): Collection
    {
        return WeightCategory::with('ageCategory')->where('active', true)->whereHas('ageCategory', fn (Builder $query) => $query->where(['active' => true, 'ranked' => true]))
            ->orderBy('position')->orderBy('id')->get()->toBase()->sortBy('ageCategory.position')->values();
    }

    /** Les athlètes qui ont des points, du premier au dernier. À points et médailles égaux, le même rang. @return Collection<int, Row> */
    public function table(string $weightCategoryId): Collection
    {
        return $this->rank([$weightCategoryId]);
    }

    /** Toutes catégories classées confondues : les points d'un athlète s'additionnent d'une catégorie à l'autre. @return Collection<int, Row> */
    public function national(?Sex $sex = null): Collection
    {
        return $this->rank($this->categories()->when($sex, fn (Collection $categories) => $categories->where('sex', $sex))->pluck('id')->all());
    }

    /**
     * @param  list<string>  $weightCategoryIds
     * @return Collection<int, Row>
     */
    private function rank(array $weightCategoryIds): Collection
    {
        $scores = [];

        foreach ($this->draws($weightCategoryIds) as $draw) {
            $standing = $this->results->standing($draw);

            // Seul de sa catégorie : premier, mais sans combat il ne gagne aucun point.
            if (! $standing['complete'] || $standing['total'] === 0) {
                continue;
            }

            foreach ($standing['places'] as ['place' => $place, 'entry' => $entry]) {
                if ($points = $draw->event->competitionLevel->pointsFor($place)) {
                    $scores[$entry->athlete_id][] = ['event' => $draw->event, 'category' => $draw->category, 'place' => $place, 'points' => $points];
                }
            }
        }

        $athletes = Athlete::with(['club.region'])->findMany(array_keys($scores))->keyBy('id');
        $rows = collect($scores)->map(function (array $results, string $id) use ($athletes): array {
            $places = array_count_values(array_column($results, 'place'));

            return [
                'rank' => 0, 'athlete' => $athletes[$id], 'points' => array_sum(array_column($results, 'points')),
                'medals' => [1 => $places[1] ?? 0, 2 => $places[2] ?? 0, 3 => $places[3] ?? 0],
                'results' => collect($results)->sortByDesc(fn (array $result): string => $result['event']->starts_on->toDateString())->values()->all(),
            ];
        });
        $score = fn (array $row): array => [$row['points'], ...array_values($row['medals'])];
        $rows = $rows->sort(fn (array $a, array $b): int => ($score($b) <=> $score($a)) ?: strcmp($a['athlete']->full_name, $b['athlete']->full_name))->values();
        $rank = 0;

        return $rows->map(function (array $row, int $index) use ($rows, $score, &$rank): array {
            $rank = $index > 0 && $score($rows[$index - 1]) === $score($row) ? $rank : $index + 1;

            return [...$row, 'rank' => $rank];
        });
    }

    /** Les rangs d'un athlète, dans chaque catégorie où il a des points. @return Collection<int, array{category: WeightCategory, rank: int, points: int}> */
    public function of(Athlete $athlete): Collection
    {
        $entered = Entry::with('category')->where('athlete_id', $athlete->id)->whereNotNull('event_category_id')->get()->pluck('category.weight_category_id')->unique();

        return $this->categories()->whereIn('id', $entered)->map(function (WeightCategory $category) use ($athlete): ?array {
            $row = $this->table($category->id)->first(fn (array $row): bool => $row['athlete']->is($athlete));

            return $row ? ['category' => $category, 'rank' => $row['rank'], 'points' => $row['points']] : null;
        })->filter()->values();
    }

    /** La première catégorie qui a des résultats, sinon la première. */
    public function defaultCategory(): ?string
    {
        $categories = $this->categories();
        $counted = Draw::with('category')->whereIn('id', $this->counted()->select('id'))->get()->pluck('category.weight_category_id');

        return ($categories->whereIn('id', $counted)->first() ?? $categories->first())?->id;
    }

    /** Compétitions commencées, dont l'administrateur choisit le niveau même une fois terminées. @return Collection<int, Event> */
    public function competitions(): Collection
    {
        return Event::where(['type' => EventType::Competition, 'status' => EventStatus::Published])->whereDate('starts_on', '<=', Event::today())
            ->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get()->toBase();
    }

    /** @param array<string, string|null> $levels compétition => niveau, vide pour ne donner aucun point */
    public function assignLevels(User $actor, array $levels): void
    {
        throw_unless($this->access->canConfigure($actor), AuthorizationException::class, __('Seul un administrateur modifie les paramètres.'));
        $levels = array_map(fn (mixed $level): mixed => $level === '' ? null : $level, $levels);
        Validator::make(['levels' => $levels], ['levels' => ['array', 'max:100'], 'levels.*' => ['nullable', 'string']])->validate();

        DB::transaction(function () use ($actor, $levels) {
            $known = CompetitionLevel::all()->keyBy('id');

            foreach (Event::whereKey(array_keys($levels))->where(['type' => EventType::Competition, 'status' => EventStatus::Published])->lockForUpdate()->get() as $event) {
                $level = $levels[$event->id];

                if ($level === $event->competition_level_id) {
                    continue;
                }

                if ($level !== null && ! $known->get($level)?->active) {
                    throw ValidationException::withMessages(["levels.{$event->id}" => __('Choisissez un niveau actif.')]);
                }

                $before = $known->get($event->competition_level_id)?->name;
                $event->forceFill(['competition_level_id' => $level])->save();
                $this->audit->record('evenement.niveau', $actor, $event, ['avant' => $before, 'apres' => $known->get($level)?->name]);
            }
        });
    }

    /**
     * Tirages de ces catégories dont les points comptent encore.
     *
     * @param  list<string>  $weightCategoryIds
     * @return Collection<int, Draw>
     */
    private function draws(array $weightCategoryIds): Collection
    {
        return $this->counted()->whereHas('category', fn (Builder $query) => $query->whereIn('weight_category_id', $weightCategoryIds))
            ->with(['event.competitionLevel', 'category', 'contests.white', 'contests.blue'])->get()->toBase()
            ->filter(fn (Draw $draw): bool => $draw->event->ends_on->addMonthsNoOverflow($draw->event->competitionLevel->valid_months)->toDateString() >= Event::today());
    }

    /** @return Builder<Draw> */
    private function counted(): Builder
    {
        $oldest = CarbonImmutable::parse(Event::today())->subMonthsNoOverflow((int) CompetitionLevel::max('valid_months'))->subDays(3)->toDateString();

        return Draw::published()->whereHas('event', fn (Builder $query) => $query->where('status', EventStatus::Published)->whereNotNull('competition_level_id')
            ->whereDate('starts_on', '<=', Event::today())->whereDate('ends_on', '>=', $oldest));
    }
}
