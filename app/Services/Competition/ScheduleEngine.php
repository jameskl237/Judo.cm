<?php

namespace App\Services\Competition;

/**
 * Répartition des combats par tatami (CMP-07), sans base de données. Les temps sont en minutes depuis le début du jour.
 *
 * Un combat attend la fin du tour précédent de sa catégorie, et ses combattants ont leur temps de repos depuis
 * leur combat précédent, même quand on ne sait pas encore lequel des deux se qualifiera.
 *
 * @phpstan-type Row array{id: string, draw: string, number: int, phase: string, round: int, pool: ?string, day: string, minutes: int, athletes: list<string>, from: list<string>}
 */
class ScheduleEngine
{
    /**
     * Le combat qui peut commencer le plus tôt passe d'abord ; à égalité, la catégorie à qui il reste le plus de chemin.
     *
     * @param  list<Row>  $contests
     * @return array<string, array<int, list<string>>> jour => tatami => combats dans l'ordre
     */
    public function plan(array $contests, int $tatamis, int $rest, int $pause): array
    {
        $contests = array_column($contests, null, 'id');
        $needs = $this->needs($contests, $rest);
        $remaining = $this->remaining($contests, $needs);
        [$queues, $free, $finish, $home] = [[], [], [], []];

        while (count($finish) < count($contests)) {
            $best = null;
            foreach ($contests as $id => $contest) {
                if (isset($finish[$id]) || array_diff_key($needs[$id], $finish) !== []) {
                    continue;
                }
                $ready = $this->ready($needs[$id], $finish);
                foreach (range(1, $tatamis) as $tatami) {
                    $at = $free[$contest['day']][$tatami] ?? 0;
                    // Ensuite : garder la catégorie sur son tatami, puis laisser le moins de temps mort.
                    $key = [max($at, $ready), -$remaining[$id], ($home[$contest['draw']] ?? $tatami) === $tatami ? 0 : 1, -$at, $contest['draw'], $contest['number'], $tatami];
                    if ($best === null || $key < $best[0]) {
                        $best = [$key, $id, $tatami];
                    }
                }
            }
            [$key, $id, $tatami] = $best;
            $contest = $contests[$id];
            $finish[$id] = $key[0] + $contest['minutes'];
            $free[$contest['day']][$tatami] = $finish[$id] + $pause;
            $home[$contest['draw']] = $tatami;
            $queues[$contest['day']][$tatami][] = $id;
        }

        return $queues;
    }

    /**
     * Heure de chaque combat pour un ordre donné, ou null si un combat y passe avant un autre dont il dépend.
     *
     * @param  list<Row>  $contests
     * @param  array<string, array<int, list<string>>>  $queues
     * @return array<string, int>|null
     */
    public function timeline(array $contests, array $queues, int $rest, int $pause): ?array
    {
        $contests = array_column($contests, null, 'id');
        $needs = $this->needs($contests, $rest);
        [$start, $finish, $free] = [[], [], []];

        do {
            $progress = false;
            foreach ($queues as $day => $tatamis) {
                foreach ($tatamis as $tatami => $queue) {
                    while ($queue !== [] && array_diff_key($needs[$queue[0]], $finish) === []) {
                        $id = array_shift($queue);
                        $start[$id] = max($free[$day][$tatami] ?? 0, $this->ready($needs[$id], $finish));
                        $finish[$id] = $start[$id] + $contests[$id]['minutes'];
                        $free[$day][$tatami] = $finish[$id] + $pause;
                        $progress = true;
                    }
                    $queues[$day][$tatami] = $queue;
                }
            }
        } while ($progress);

        return count($start) === count($contests) ? $start : null;
    }

    /**
     * Les combats à finir avant chacun, avec les minutes à attendre ensuite.
     *
     * @param  array<string, Row>  $contests
     * @return array<string, array<string, int>>
     */
    private function needs(array $contests, int $rest): array
    {
        $needs = array_fill_keys(array_keys($contests), []);
        $draws = [];
        foreach ($contests as $contest) {
            $draws[$contest['draw']][] = $contest;
        }

        foreach ($draws as $rows) {
            usort($rows, fn (array $a, array $b): int => $a['number'] <=> $b['number']);
            [$done, $stage, $previous, $name] = [[], [], [], null];

            foreach ($rows as $contest) {
                // Les combats sont numérotés dans l'ordre des tours.
                if ($name !== $contest['phase'].$contest['round']) {
                    [$name, $previous, $stage] = [$contest['phase'].$contest['round'], $stage, []];
                }
                $need = array_fill_keys($previous, 0);
                foreach ($done as $other) {
                    $linked = array_intersect($contest['athletes'], $other['athletes']) !== []
                        || array_intersect($contest['from'], ["winner:{$other['number']}", "loser:{$other['number']}"]) !== []
                        || ($other['pool'] !== null && array_filter($contest['from'], fn (string $from): bool => str_starts_with($from, "pool:{$other['pool']}:")) !== []);
                    if ($linked) {
                        $need[$other['id']] = $rest;
                    }
                }
                $needs[$contest['id']] = $need;
                $stage[] = $contest['id'];
                $done[] = $contest;
            }
        }

        return $needs;
    }

    /**
     * Minutes qu'il faut encore à la catégorie, de ce combat à sa finale.
     *
     * @param  array<string, Row>  $contests
     * @param  array<string, array<string, int>>  $needs
     * @return array<string, int>
     */
    private function remaining(array $contests, array $needs): array
    {
        $after = array_fill_keys(array_keys($contests), 0);
        $remaining = [];
        uasort($contests, fn (array $a, array $b): int => $b['number'] <=> $a['number']);

        foreach ($contests as $id => $contest) {
            $remaining[$id] = $contest['minutes'] + $after[$id];
            foreach ($needs[$id] as $other => $wait) {
                $after[$other] = max($after[$other], $wait + $remaining[$id]);
            }
        }

        return $remaining;
    }

    /**
     * @param  array<string, int>  $needs
     * @param  array<string, int>  $finish
     */
    private function ready(array $needs, array $finish): int
    {
        $ready = 0;
        foreach ($needs as $id => $wait) {
            $ready = max($ready, $finish[$id] + $wait);
        }

        return $ready;
    }
}
