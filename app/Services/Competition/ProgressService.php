<?php

namespace App\Services\Competition;

use App\Enums\ContestPhase;
use App\Enums\ContestState;
use App\Enums\WinReason;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\WeighIn;
use Illuminate\Database\Eloquent\Collection;

/** Après chaque résultat validé, place les combattants dans la suite du tirage (CMP-19). Le tableau tiré ne change jamais. */
class ProgressService
{
    /** Valeur d'une victoire en poule. */
    private const POINTS = ['ippon' => 100, 'waza_ari' => 10, 'yuko' => 1];

    public function __construct(private PoolRanking $ranking) {}

    /**
     * À appeler dans la transaction qui valide le résultat.
     *
     * @return list<int> numéros des combats dont un combattant vient d'être connu
     */
    public function advance(string $drawId): array
    {
        $contests = Contest::where('draw_id', $drawId)->orderBy('id')->lockForUpdate()->get();
        $changed = [];

        do {
            $again = false;
            foreach ($contests as $contest) {
                if ($contest->state !== ContestState::Pending && ! ($contest->isBye() && $contest->white_entry_id === null)) {
                    continue;
                }
                $sides = ['white' => $this->source($contests, $contest, 'white'), 'blue' => $this->source($contests, $contest, 'blue')];
                foreach ($sides as $side => [, $entryId]) {
                    $contest->{"{$side}_entry_id"} ??= $entryId;
                }
                if ($contest->isBye()) {
                    $contest->winner_entry_id = $contest->white_entry_id;
                } elseif ($sides['white'][0] && $sides['blue'][0] && ! ($contest->white_entry_id && $contest->blue_entry_id)) {
                    // Double disqualification au tour d'avant : l'adversaire passe sans combattre, ou personne.
                    $contest->forceFill([
                        'state' => ContestState::Finished, 'winner_entry_id' => $contest->white_entry_id ?? $contest->blue_entry_id, 'win_reason' => WinReason::Forfeit, 'finished_at' => now(),
                    ]);
                }
                if ($contest->isDirty()) {
                    $contest->save();
                    $again = true;
                    $contest->number && $changed[] = $contest->number;
                }
            }
        } while ($again);

        return array_values(array_unique($changed));
    }

    /**
     * Retire de la suite du tirage ceux que ce combat y a placés : son résultat va être corrigé (CMP-14).
     * Rien ne change si un combat suivant est déjà appelé : il est rendu à l'appelant, qui refuse.
     *
     * @return array{blocking: ?Contest, emptied: list<int>}
     */
    public function retract(Contest $contest): array
    {
        $contests = Contest::where('draw_id', $contest->draw_id)->orderBy('id')->lockForUpdate()->get();
        [$queue, $places] = [[$contest], []];

        while ($source = array_shift($queue)) {
            foreach ($contests as $row) {
                $filled = array_filter($row->sidesFrom($source), fn (string $side): bool => $row->{"{$side}_entry_id"} !== null);
                // Terminé sans combattant à cette place : gagné sans adversaire, à cause de ce résultat.
                if ($filled === [] && ! ($row->comesFrom($source) && $row->state === ContestState::Finished)) {
                    continue;
                }
                if ($row->called_at !== null) {
                    return ['blocking' => $row, 'emptied' => []];
                }
                if ($row->state === ContestState::Finished || $row->isBye()) {
                    $queue[$row->id] = $row;
                }
                $places[$row->id] = array_unique([...$places[$row->id] ?? [], ...$filled]);
            }
        }

        foreach ($places as $id => $sides) {
            $row = $contests->find($id);
            $row->forceFill([
                ...array_fill_keys(array_map(fn (string $side): string => "{$side}_entry_id", $sides), null), 'winner_entry_id' => null, 'win_reason' => null, 'finished_at' => null,
                'state' => $row->isBye() ? ContestState::Bye : ContestState::Pending,
            ])->save();
        }

        return ['blocking' => null, 'emptied' => $contests->only(array_keys($places))->pluck('number')->filter()->sort()->values()->all()];
    }

    /** Le vainqueur de la catégorie : celui de la finale, ou le premier d'une poule unique terminée. Null tant qu'il n'est pas connu. */
    public function champion(Draw $draw): ?Entry
    {
        $final = $draw->contests->where('phase', ContestPhase::Bracket)->firstWhere('round', 2);

        if ($final) {
            return $final->victor();
        }

        $pool = $draw->contests->where('phase', ContestPhase::Pool);
        $over = $pool->isNotEmpty() && $pool->every(fn (Contest $contest): bool => $contest->state === ContestState::Finished);
        $winner = $over && $pool->whereNotNull('winner_entry_id')->isNotEmpty() ? $this->rank($pool)[0] : null;

        return $winner ? $draw->contests->flatMap(fn (Contest $contest): array => [$contest->white, $contest->blue])->firstWhere('id', $winner) : null;
    }

    /**
     * Le combattant attendu à cette place.
     *
     * @param  Collection<int, Contest>  $contests
     * @return array{bool, ?string} connu ou pas encore, et l'engagement ; connu sans engagement : personne ne viendra
     */
    private function source(Collection $contests, Contest $contest, string $side): array
    {
        if ($contest->{"{$side}_entry_id"}) {
            return [true, $contest->{"{$side}_entry_id"}];
        }

        if (! $from = $contest->{"{$side}_from"}) {
            return [false, null];
        }

        [$kind, $target, $rank] = [...explode(':', $from), null];

        if ($kind === 'pool') {
            $pool = $contests->where('phase', ContestPhase::Pool)->where('pool', $target);

            return $pool->every(fn (Contest $row): bool => $row->state === ContestState::Finished) ? [true, $this->rank($pool)[(int) $rank - 1] ?? null] : [false, null];
        }

        $source = $contests->firstWhere('number', (int) $target);

        if ($source?->state !== ContestState::Finished) {
            return [false, null];
        }

        if ($kind === 'winner' || $source->winner_entry_id === null) {
            return [true, $source->winner_entry_id];
        }

        return [true, $source->winner_entry_id === $source->white_entry_id ? $source->blue_entry_id : $source->white_entry_id];
    }

    /** Classement d'une poule terminée. @param Collection<int, Contest> $pool @return list<string> engagements, du premier au dernier */
    public function rank(Collection $pool): array
    {
        $rows = $pool->toBase()->map(fn (Contest $contest): array => [
            'white' => $contest->white_entry_id, 'blue' => $contest->blue_entry_id, 'winner' => $contest->winner_entry_id, 'points' => $this->points($contest), 'ms' => $contest->result['ms'] ?? 0,
        ])->values()->all();
        $weights = WeighIn::whereIn('entry_id', [...array_column($rows, 'white'), ...array_column($rows, 'blue')])->oldest('id')->pluck('weight_kg', 'entry_id');

        return $this->ranking->rank($rows, $weights->map(fn ($weight): float => (float) $weight)->all());
    }

    private function points(Contest $contest): int
    {
        if ($contest->winner_entry_id === null) {
            return 0;
        }

        // Désigné par les arbitres à égalité : le plus petit avantage.
        if ($contest->win_reason === WinReason::Decision) {
            return self::POINTS['yuko'];
        }

        if ($contest->win_reason !== WinReason::Score) {
            return self::POINTS['ippon'];
        }

        $score = $contest->result[$contest->winner_entry_id === $contest->white_entry_id ? 'white' : 'blue'] ?? [];

        return ($score['waza_ari'] ?? 0) > 0 ? self::POINTS['waza_ari'] : self::POINTS['yuko'];
    }
}
