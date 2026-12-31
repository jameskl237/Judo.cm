<?php

namespace App\Services\Competition;

use App\Enums\ContestPhase;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use Illuminate\Support\Collection;

/** Prépare l'animation d'un tirage déjà fait (CMP-05) : elle le rejoue place par place et ne tire rien elle-même. */
class DrawReveal
{
    /**
     * Têtes de série d'abord, puis les autres places dans l'ordre du tableau, ou une par poule à tour de rôle.
     *
     * @return array{tree: bool, boxes: list<array{title: string, slots: list<array{entry: ?Entry, blue: bool, seed: ?int}>}>, order: list<array{id: string, name: string, club: string, place: string, seed: ?int}>}
     */
    public function of(Draw $draw): array
    {
        $seeds = $draw->seeds();
        $pools = $draw->contests->toBase()->where('phase', ContestPhase::Pool)->groupBy('pool')->sortKeys();
        $boxes = $pools->isNotEmpty() ? $this->pools($pools) : $this->firstRound($draw->rounds()->first());
        $order = [];

        foreach ($boxes as $box => ['title' => $title, 'slots' => $slots]) {
            foreach ($slots as $position => ['entry' => $entry, 'blue' => $blue]) {
                $boxes[$box]['slots'][$position]['seed'] = $seed = $seeds[$entry?->id] ?? null;
                if ($entry) {
                    $order[] = [
                        'id' => $entry->id, 'name' => $entry->person_name, 'club' => $entry->club->name, 'seed' => $seed,
                        'place' => $pools->isNotEmpty() || count($slots) === 1 || $slots[1]['entry'] === null ? $title : $title.' · '.($blue ? __('Bleu') : __('Blanc')),
                        'rank' => [$seed ?? PHP_INT_MAX, ...($pools->isNotEmpty() ? [$position, $box] : [$box, $position])],
                    ];
                }
            }
        }
        usort($order, fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);

        return [
            'tree' => $pools->isEmpty() && count($boxes) > 1,
            'boxes' => $boxes,
            'order' => array_map(fn (array $row): array => Collection::make($row)->except('rank')->all(), $order),
        ];
    }

    /** @param Collection<string, Collection<int, Contest>> $pools @return list<array{title: string, slots: list<array{entry: ?Entry, blue: bool}>}> */
    private function pools(Collection $pools): array
    {
        return $pools->map(fn (Collection $contests, string $pool): array => [
            'title' => $pools->count() > 1 ? __('Poule :name', ['name' => $pool]) : __('Poule unique'),
            'slots' => $contests->sortBy('number')->flatMap(fn (Contest $contest): array => [$contest->white, $contest->blue])->filter()->unique('id')
                ->map(fn (Entry $entry): array => ['entry' => $entry, 'blue' => false])->values()->all(),
        ])->values()->all();
    }

    /** Le premier tour seulement : ensuite, ce sont des combats à gagner. @param Collection<int, Contest> $contests @return list<array{title: string, slots: list<array{entry: ?Entry, blue: bool}>}> */
    private function firstRound(Collection $contests): array
    {
        return $contests->sortBy('position')->map(fn (Contest $contest): array => [
            'title' => match (true) {
                ! $contest->isBye() => __('Combat :number', ['number' => $contest->number]),
                $contest->round === 2 => __('Vainqueur sans combat'),
                default => __('Exempt'),
            },
            'slots' => [['entry' => $contest->white, 'blue' => false], ...($contest->isBye() && $contest->round === 2 ? [] : [['entry' => $contest->isBye() ? null : $contest->blue, 'blue' => true]])],
        ])->values()->all();
    }
}
