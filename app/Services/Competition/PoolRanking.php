<?php

namespace App\Services\Competition;

/**
 * Classement d'une poule, sans base de données : victoires, valeur des victoires, rencontre directe, temps de combat, puis poids.
 * L'ordre des critères est à confirmer par la fédération.
 *
 * @phpstan-type Row array{white: string, blue: string, winner: ?string, points: int, ms: int}
 */
class PoolRanking
{
    /**
     * @param  list<Row>  $contests  points : valeur de la victoire ; ms : durée du combat
     * @param  array<string, float>  $weights  engagement => poids mesuré
     * @return list<string> engagements, du premier au dernier
     */
    public function rank(array $contests, array $weights = []): array
    {
        $table = [];

        foreach ($contests as $contest) {
            foreach (['white', 'blue'] as $side) {
                $table[$contest[$side]] ??= ['wins' => 0, 'points' => 0, 'ms' => 0];
            }
            if ($contest['winner'] !== null) {
                $table[$contest['winner']]['wins']++;
                $table[$contest['winner']]['points'] += $contest['points'];
                $table[$contest['winner']]['ms'] += $contest['ms'];
            }
        }

        $groups = [];
        foreach ($table as $id => $row) {
            $groups[sprintf('%04d-%08d', $row['wins'], $row['points'])][] = (string) $id;
        }
        krsort($groups);
        $ranked = [];

        foreach ($groups as $group) {
            // Entre deux égaux seulement : à trois, les rencontres directes peuvent tourner en rond.
            $direct = count($group) === 2 ? $this->winnerBetween($contests, $group) : null;
            usort($group, fn (string $a, string $b): int => [$a !== $direct, $table[$a]['ms'], $weights[$a] ?? 0, $a] <=> [$b !== $direct, $table[$b]['ms'], $weights[$b] ?? 0, $b]);
            array_push($ranked, ...$group);
        }

        return $ranked;
    }

    /** @param list<Row> $contests @param list<string> $pair */
    private function winnerBetween(array $contests, array $pair): ?string
    {
        foreach ($contests as $contest) {
            if (array_diff($pair, [$contest['white'], $contest['blue']]) === []) {
                return $contest['winner'];
            }
        }

        return null;
    }
}
