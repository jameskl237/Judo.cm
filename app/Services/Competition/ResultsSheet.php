<?php

namespace App\Services\Competition;

use App\Enums\Sex;
use App\Models\Contest;
use App\Models\Entry;
use Illuminate\Support\Collection;

/**
 * Palmarès à imprimer (CMP-21), sur le modèle des documents que la fédération publie : une carte par catégorie,
 * puis le classement des délégations.
 *
 * @phpstan-import-type Standing from ResultsService
 *
 * @phpstan-type Delegation array{rank: int, code: string, name: string, counts: array<int, int>}
 */
class ResultsSheet
{
    /** Les lignes d'une carte, remplies ou non. */
    public const PLACES = [1, 2, 3, 3, 5, 5, 7, 7];

    private const CARDS = 6;

    private const ROWS = 26;

    /**
     * Les cartes, par âge et par sexe, six par page.
     *
     * @param  Collection<int, Standing>  $standings
     * @return list<array{age: string, sex: string, complete: bool, cards: list<array{title: string, complete: bool, rows: list<array{place: int, name: string, code: string}>}>}>
     */
    public function pages(Collection $standings, bool $clubs): array
    {
        $pages = [];

        foreach ($standings->groupBy(fn (array $row): string => $row['draw']->category->age_name.'|'.$row['draw']->category->sex->value) as $group) {
            $category = $group->first()['draw']->category;

            foreach ($group->chunk(self::CARDS) as $chunk) {
                $pages[] = [
                    'age' => __($category->age_name), 'sex' => $category->sex === Sex::Male ? __('Hommes') : __('Femmes'), 'complete' => $chunk->every('complete'),
                    'cards' => $chunk->map(fn (array $row): array => ['title' => ($row['draw']->category->is_over ? '+' : '−').$row['draw']->category->limit_kg.' kg', 'complete' => $row['complete'], 'rows' => $this->rows($row['places'], $clubs)])->values()->all(),
                ];
            }
        }

        return $pages;
    }

    /**
     * Classement des délégations : or, argent, bronze, puis cinquièmes et septièmes places. À égalité partout, même rang.
     *
     * @param  Collection<int, Standing>  $standings
     * @return array{pages: list<list<Delegation>>, entered: int, placed: int, medals: int}
     */
    public function delegations(Collection $standings, bool $clubs): array
    {
        $key = fn (Entry $entry): string => $clubs ? $entry->club_id : $entry->club->region_id;
        $table = [];

        foreach ($standings->flatMap(fn (array $row): array => $row['places']) as ['place' => $place, 'entry' => $entry]) {
            $table[$key($entry)] ??= ['code' => self::code($entry, $clubs), 'name' => $clubs ? $entry->club->name : $entry->club->region->name, 'counts' => array_fill_keys(self::PLACES, 0)];
            if (isset($table[$key($entry)]['counts'][$place])) {
                $table[$key($entry)]['counts'][$place]++;
            }
        }

        $table = array_filter($table, fn (array $row): bool => array_sum($row['counts']) > 0);
        usort($table, fn (array $a, array $b): int => array_values($b['counts']) <=> array_values($a['counts']) ?: strnatcasecmp($a['name'], $b['name']));
        $rank = 0;

        foreach ($table as $i => $row) {
            $rank = $i > 0 && $table[$i - 1]['counts'] === $row['counts'] ? $rank : $i + 1;
            $table[$i] = ['rank' => $rank, ...$row];
        }

        $entries = $standings->flatMap(fn (array $row): Collection => $row['draw']->contests->toBase()->flatMap(fn (Contest $contest): array => array_filter([$contest->white, $contest->blue])));

        return [
            'pages' => array_chunk($table, self::ROWS), 'entered' => $entries->map($key)->unique()->count(), 'placed' => count($table),
            'medals' => count(array_filter($table, fn (array $row): bool => $row['counts'][1] + $row['counts'][2] + $row['counts'][3] > 0)),
        ];
    }

    /** @param list<array{place: int, entry: Entry}> $places @return list<array{place: int, name: string, code: string}> */
    private function rows(array $places, bool $clubs): array
    {
        $byPlace = collect($places)->groupBy('place');

        return array_map(function (int $place) use ($byPlace, $clubs): array {
            $entry = $byPlace->get($place)?->shift()['entry'] ?? null;

            return ['place' => $place, 'name' => $entry ? mb_strtoupper($entry->athlete->last_name).', '.$entry->athlete->first_name : '', 'code' => $entry ? self::code($entry, $clubs) : ''];
        }, self::PLACES);
    }

    private static function code(Entry $entry, bool $clubs): string
    {
        return $clubs ? ($entry->club->acronym ?: mb_strtoupper(mb_substr($entry->club->name, 0, 6))) : $entry->club->region->code;
    }
}
