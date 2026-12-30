<?php

namespace App\Services\Competition;

use App\Enums\ContestPhase;
use App\Enums\ContestState;
use App\Enums\DrawFormat;
use App\Events\ResultsPublished;
use App\Http\Resources\DrawResource;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Résultats et podiums (CMP-20), déduits des combats validés : rien n'est stocké, un résultat corrigé corrige le podium.
 *
 * @phpstan-type Place array{place: int, entry: Entry}
 * @phpstan-type Standing array{draw: Draw, places: list<Place>, done: int, total: int, complete: bool}
 */
class ResultsService
{
    private const FIGHTERS = ['draw.category', 'white.athlete', 'white.club.region', 'blue.athlete', 'blue.club.region'];

    public function __construct(private DrawService $draws, private ProgressService $progress, private NotificationService $notifications) {}

    /** Les catégories tirées, dans l'ordre de la compétition. @return Collection<int, Standing> */
    public function categories(Event $event): Collection
    {
        return $this->draws->public($event)->with(DrawResource::RELATIONS)->get()->sortBy('category.position')->values()->toBase()->map($this->standing(...));
    }

    /** @return Standing une place n'apparaît qu'une fois définitive */
    public function standing(Draw $draw): array
    {
        $contests = $draw->contests->reject(fn (Contest $contest): bool => $contest->isBye());
        $done = $contests->where('state', ContestState::Finished)->count();

        return ['draw' => $draw, 'places' => $this->places($draw), 'done' => $done, 'total' => $contests->count(), 'complete' => $done === $contests->count()];
    }

    /** Combats appelés dont le résultat n'est pas validé, un par tatami. @return Collection<int, Contest> */
    public function live(Event $event): Collection
    {
        return $this->contests($event)->whereNotNull('called_at')->where('state', '!=', ContestState::Finished)->with(self::FIGHTERS)->orderBy('tatami')->get()->toBase();
    }

    /** Derniers résultats validés, sans les victoires sans adversaire. @return Collection<int, Contest> */
    public function latest(Event $event, int $limit = 10): Collection
    {
        return $this->contests($event)->whereNotNull('called_at')->where('state', ContestState::Finished)->with(['publicVideo', ...self::FIGHTERS])->latest('finished_at')->latest('id')->limit($limit)->get()->toBase();
    }

    /** La compétition a commencé : la page des résultats a quelque chose à montrer. */
    public function hasStarted(Event $event): bool
    {
        return $this->contests($event)->whereNotNull('called_at')->exists();
    }

    /**
     * Après un résultat validé : si c'était le dernier de la catégorie, son podium est annoncé.
     * À appeler dans la transaction qui valide le résultat.
     */
    public function announce(Contest $contest, bool $corrected): void
    {
        $draw = Draw::with(DrawResource::RELATIONS)->findOrFail($contest->draw_id);
        $standing = $this->standing($draw);

        if (! $standing['complete']) {
            return;
        }

        $medals = array_filter($standing['places'], fn (array $row): bool => $row['place'] <= 3);
        $event = $draw->event;
        $url = route('calendar.results', $event, absolute: false).'#c-'.$draw->event_category_id;

        foreach (array_unique(array_map(fn (array $row): string => $row['entry']->club_id, $medals)) as $clubId) {
            $this->notifications->toClub($clubId, new InAppNotification(Phrase::of($corrected ? 'Podium corrigé' : 'Podium publié'), $draw->category->phrase(' · '.$event->title), 'medal', $url));
        }

        ResultsPublished::dispatch($event->id, ['id' => $draw->event_category_id, 'label' => Phrase::french(fn (): string => $draw->category->label)], array_map(self::row(...), array_values($medals)));
    }

    /** @param Place $row @return array<string, mixed> */
    public static function row(array $row): array
    {
        return ['place' => $row['place'], ...self::fighter($row['entry'])];
    }

    /** @return array<string, mixed> */
    public static function fighter(Entry $entry): array
    {
        return [
            'entry_id' => $entry->id, 'athlete' => ['id' => $entry->athlete_id, 'name' => $entry->person_name], 'club' => $entry->club->only(['id', 'name']), 'region' => $entry->club->region->code,
        ];
    }

    /** @return list<Place> */
    private function places(Draw $draw): array
    {
        if ($draw->format === DrawFormat::Pool) {
            return $this->poolPlaces($draw);
        }

        $places = [];

        foreach ($draw->contests as $contest) {
            [$first, $second] = match (true) {
                $contest->phase === ContestPhase::Bracket && $contest->round === 2 => [1, 2],
                $contest->phase === ContestPhase::Bronze => [3, 5],
                $contest->phase === ContestPhase::Repechage => [null, 7],
                default => [null, null],
            };

            if ($first === null && $second === null) {
                continue;
            }

            // Un exempt est désigné dès que son athlète est connu. Deux disqualifiés : la place reste vide.
            $winner = $contest->isBye() ? $contest->white_entry_id : ($contest->state === ContestState::Finished ? $contest->winner_entry_id : null);

            foreach ([$contest->white, $contest->blue] as $entry) {
                if ($winner && $entry && $place = $entry->id === $winner ? $first : $second) {
                    $places[] = ['place' => $place, 'entry' => $entry];
                }
            }
        }

        return collect($places)->sortBy('place')->values()->all();
    }

    /** Une poule ne se classe qu'une fois tous ses combats validés, avec les places d'un tableau : 1, 2, 3, 3, 5, 5, 7, 7, puis 9. @return list<Place> */
    private function poolPlaces(Draw $draw): array
    {
        if ($draw->contests->contains(fn (Contest $contest): bool => $contest->state !== ContestState::Finished)) {
            return [];
        }

        // Aucune victoire dans la poule : personne à classer.
        if ($draw->contests->whereNotNull('winner_entry_id')->isEmpty()) {
            return [];
        }

        $entries = $draw->contests->flatMap(fn (Contest $contest): array => [$contest->white, $contest->blue])->filter()->keyBy('id');

        $ranked = $this->progress->rank($draw->contests);

        return array_map(fn (string $id, int $rank): array => ['place' => ResultsSheet::PLACES[$rank] ?? 9, 'entry' => $entries[$id]], $ranked, array_keys($ranked));
    }

    /** @return Builder<Contest> */
    private function contests(Event $event): Builder
    {
        return Contest::whereNotNull('number')->whereIn('draw_id', $this->draws->public($event)->select('id'));
    }
}
