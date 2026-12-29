<?php

namespace Tests\Unit\Competition;

use App\Services\Competition\RefereeEngine;
use PHPUnit\Framework\TestCase;

/** Affectation des arbitres (CMP-08). */
class RefereeEngineTest extends TestCase
{
    /** @return array<string, mixed> */
    private function contest(string $id, int $start, array $clubs = [], int $tatami = 1, array $possible = []): array
    {
        return ['id' => $id, 'start' => $start, 'end' => $start + 4, 'tatami' => $tatami, 'clubs' => $clubs, 'possible' => [...$clubs, ...$possible]];
    }

    public function test_no_referee_shares_a_club_or_has_two_contests_at_once_and_work_is_shared(): void
    {
        $contests = [];
        foreach (range(0, 39) as $slot) {
            foreach ([1, 2, 3] as $tatami) {
                $contests[] = $this->contest("$slot-$tatami", $slot * 6 + $tatami, ['c'.($slot + $tatami) % 6, 'c'.($slot + 2 * $tatami) % 6], $tatami);
            }
        }
        $referees = [];
        foreach (range(0, 17) as $n) {
            $referees["r$n"] = ['c'.$n % 6];
        }
        $places = (new RefereeEngine)->complete($contests, $referees, [], 3);
        $busy = [];
        foreach ($contests as $contest) {
            $this->assertSame([1, 2, 3], array_keys($places[$contest['id']]));
            $this->assertCount(3, array_unique($places[$contest['id']]));
            foreach ($places[$contest['id']] as $referee) {
                $this->assertNotContains($referees[$referee][0], $contest['clubs']);
                foreach ($busy[$referee] ?? [] as $start) {
                    $this->assertGreaterThanOrEqual(4, abs($start - $contest['start']));
                }
                $busy[$referee][] = $contest['start'];
            }
        }
        $loads = array_map(count(...), $busy);
        $this->assertCount(18, $loads);
        $this->assertLessThanOrEqual(3, max($loads) - min($loads));
        $this->assertSame([], array_filter((new RefereeEngine)->obstacles($contests, $referees, $places), fn (array $row, string $id): bool => array_intersect(array_keys($row), $places[$id]) !== [], ARRAY_FILTER_USE_BOTH));
    }

    public function test_a_busy_referee_is_swapped_when_only_they_can_take_the_contest(): void
    {
        // « a » seul convient au second combat, mais le premier le prend d'abord.
        $contests = [$this->contest('1', 0, [], 1), $this->contest('2', 0, ['y'], 2)];
        $places = (new RefereeEngine)->complete($contests, ['a' => ['x'], 'b' => ['y']], [], 1);
        $this->assertSame([[1 => 'b'], [1 => 'a']], [$places['1'], $places['2']]);
    }

    public function test_valid_choices_are_kept_and_impossible_places_stay_empty(): void
    {
        $contests = [$this->contest('1', 0, ['x']), $this->contest('2', 10, ['y'])];
        $places = (new RefereeEngine)->complete($contests, ['a' => ['x'], 'b' => ['z']], ['1' => [1 => 'a'], '2' => [2 => 'a', 1 => 'parti', 3 => 'b']], 2);
        $this->assertSame([1 => 'b'], $places['1']);
        ksort($places['2']);
        $this->assertSame([1 => 'b', 2 => 'a'], $places['2']);
    }

    public function test_a_club_that_may_qualify_is_avoided_when_possible(): void
    {
        $final = [$this->contest('f', 0, [], 1, ['x'])];
        $this->assertSame([1 => 'b'], (new RefereeEngine)->complete($final, ['a' => ['x'], 'b' => ['z']], [], 1)['f']);
        $this->assertSame([1 => 'a'], (new RefereeEngine)->complete($final, ['a' => ['x']], [], 1)['f']);
    }
}
