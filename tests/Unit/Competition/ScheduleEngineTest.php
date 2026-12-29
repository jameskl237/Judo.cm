<?php

namespace Tests\Unit\Competition;

use App\Services\Competition\DrawEngine;
use App\Services\Competition\ScheduleEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Répartition des combats par tatami (CMP-07). */
class ScheduleEngineTest extends TestCase
{
    private const REST = 10;

    private const PAUSE = 2;

    /** @param array<string, int|array{int, array<string, mixed>}> $draws nom => effectif, et critères @return list<array<string, mixed>> */
    private function contests(array $draws, string $day = '2027-03-14'): array
    {
        $rows = [];
        foreach ($draws as $name => $size) {
            [$count, $settings] = is_array($size) ? $size : [$size, []];
            $entrants = array_map(fn (int $n): array => ['entry_id' => sprintf('%s%03d', $name, $n), 'club_id' => 'c'.$n % 4, 'region_id' => 'r', 'seed' => null], range(1, $count));
            $result = (new DrawEngine)->run($entrants, ['version' => 2, 'format' => null, 'pool_max' => 5, 'groups_max' => null, 'seeds' => 4, 'separate_clubs' => true, 'separate_regions' => false, ...$settings], $name);
            foreach (array_filter($result['contests'], fn (array $contest): bool => ! $contest['bye']) as $contest) {
                $rows[] = [
                    'id' => "{$name}-{$contest['number']}", 'draw' => $name, 'number' => $contest['number'], 'phase' => $contest['phase'], 'round' => $contest['round'], 'pool' => $contest['pool'],
                    'day' => $day, 'minutes' => 4, 'athletes' => array_values(array_filter([$contest['white'], $contest['blue']])), 'from' => array_values(array_filter([$contest['white_from'], $contest['blue_from']])),
                ];
            }
        }

        return $rows;
    }

    /** Joue les combats avec des vainqueurs au hasard : chacun a son repos, et aucun tatami n'a deux combats à la fois. */
    private function assertPlayable(array $contests, array $queues, array $start, int $luck): void
    {
        $byId = array_column($contests, null, 'id');
        foreach ($queues as $tatamis) {
            foreach ($tatamis as $queue) {
                foreach (array_slice($queue, 1) as $i => $id) {
                    $this->assertGreaterThanOrEqual($start[$queue[$i]] + 4 + self::PAUSE, $start[$id]);
                }
            }
        }

        mt_srand($luck);
        [$result, $members, $lastFight] = [[], [], []];
        usort($contests, fn (array $a, array $b): int => [$a['draw'], $a['number']] <=> [$b['draw'], $b['number']]);
        foreach ($contests as $contest) {
            $people = $contest['athletes'];
            foreach ($contest['from'] as $from) {
                [$kind, $target, $rank] = [...explode(':', $from), null];
                if ($kind === 'pool') {
                    $ids = $members[$contest['draw'].$target];
                    sort($ids);
                    $people[] = $ids[$rank - 1];
                } else {
                    $people[] = $result["{$contest['draw']}-{$target}"][$kind];
                }
            }
            $this->assertCount(2, array_unique($people));
            foreach ($people as $person) {
                if (isset($lastFight[$person])) {
                    $this->assertGreaterThanOrEqual($lastFight[$person] + 4 + self::REST, $start[$contest['id']], $contest['id']);
                }
                $lastFight[$person] = $start[$contest['id']];
            }
            if ($contest['pool'] !== null) {
                $members[$contest['draw'].$contest['pool']] = array_values(array_unique([...$members[$contest['draw'].$contest['pool']] ?? [], ...$people]));
            }
            $winner = mt_rand(0, 1);
            $result[$contest['id']] = ['winner' => $people[$winner], 'loser' => $people[1 - $winner]];
        }

        // Les tours d'une catégorie se suivent.
        $end = [];
        foreach ($contests as $contest) {
            $stage = $contest['draw'].$contest['phase'].$contest['round'];
            foreach ($end[$contest['draw']] ?? [] as $other => $time) {
                if ($other !== $stage) {
                    $this->assertGreaterThanOrEqual($time, $start[$contest['id']]);
                }
            }
            $end[$contest['draw']][$stage] = max($end[$contest['draw']][$stage] ?? 0, $start[$contest['id']] + 4);
        }
        $this->assertCount(count($byId), $start);
    }

    /** @return array<string, array{array<string, mixed>, int}> */
    public static function competitions(): array
    {
        return [
            'une petite poule' => [['a' => 3], 2],
            'deux athlètes' => [['a' => 2], 1],
            'poules puis tableau' => [['a' => [9, ['format' => 'groups']], 'b' => 4], 3],
            'tableaux avec exempts' => [['a' => 11, 'b' => 23, 'c' => 6, 'd' => 5], 3],
            'ancienne numérotation' => [['a' => [16, ['version' => 1]]], 2],
            'un seul tatami' => [['a' => 8, 'b' => 8], 1],
        ];
    }

    #[DataProvider('competitions')]
    public function test_everyone_rests_and_rounds_follow_each_other(array $draws, int $tatamis): void
    {
        $contests = $this->contests($draws);
        $engine = new ScheduleEngine;
        $queues = $engine->plan($contests, $tatamis, self::REST, self::PAUSE);
        $start = $engine->timeline($contests, $queues, self::REST, self::PAUSE);
        $this->assertNotNull($start);
        $this->assertLessThanOrEqual($tatamis, count($queues['2027-03-14']));
        foreach (range(1, 5) as $luck) {
            $this->assertPlayable($contests, $queues, $start, $luck);
        }
        $this->assertSame($queues, $engine->plan($contests, $tatamis, self::REST, self::PAUSE));
    }

    public function test_tatamis_are_shared_and_days_are_independent(): void
    {
        $engine = new ScheduleEngine;
        $contests = $this->contests(['a' => 32, 'b' => 32, 'c' => 32]);
        $one = max($engine->timeline($contests, $engine->plan($contests, 1, 10, 2), 10, 2));
        $three = max($engine->timeline($contests, $queues = $engine->plan($contests, 3, 10, 2), 10, 2));
        $this->assertLessThan($one * .45, $three);
        $this->assertLessThanOrEqual(3, max(array_map(count(...), $queues['2027-03-14'])) - min(array_map(count(...), $queues['2027-03-14'])));

        $contests = [...$this->contests(['a' => 8]), ...$this->contests(['b' => 8], '2027-03-15')];
        $queues = $engine->plan($contests, 1, 10, 2);
        $start = $engine->timeline($contests, $queues, 10, 2);
        $this->assertSame([0, 0], [$start[$queues['2027-03-14'][1][0]], $start[$queues['2027-03-15'][1][0]]]);
    }

    public function test_an_impossible_order_is_detected(): void
    {
        $engine = new ScheduleEngine;
        $contests = $this->contests(['a' => 8]);
        $queue = $engine->plan($contests, 1, 10, 2)['2027-03-14'][1];
        $this->assertNull($engine->timeline($contests, ['2027-03-14' => [1 => array_reverse($queue)]], 10, 2));
        // La finale seule sur un autre tatami attend quand même les demi-finales.
        $final = array_pop($queue);
        $start = $engine->timeline($contests, ['2027-03-14' => [2 => [$final], 1 => $queue]], 10, 2);
        $this->assertSame(max($start), $start[$final]);
    }
}
