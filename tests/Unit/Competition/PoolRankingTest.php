<?php

namespace Tests\Unit\Competition;

use App\Services\Competition\PoolRanking;
use PHPUnit\Framework\TestCase;

/** Classement d'une poule (CMP-19). */
class PoolRankingTest extends TestCase
{
    /** @param list<array{string, string, ?string, int, int}> $rows @param array<string, float> $weights */
    private function rank(array $rows, array $weights = []): string
    {
        return implode('', (new PoolRanking)->rank(array_map(fn (array $row): array => array_combine(['white', 'blue', 'winner', 'points', 'ms'], $row), $rows), $weights));
    }

    public function test_wins_then_their_value_then_the_direct_contest_decide(): void
    {
        $this->assertSame('ABC', $this->rank([['A', 'B', 'A', 1, 9000], ['B', 'C', 'B', 100, 9000], ['C', 'A', 'A', 1, 9000]]));
        // A, B et C ont chacun une victoire : la valeur, puis le temps.
        $this->assertSame('BAC', $this->rank([['A', 'B', 'A', 10, 9000], ['B', 'C', 'B', 100, 9000], ['C', 'A', 'C', 1, 9000]]));
        $this->assertSame('CAB', $this->rank([['A', 'B', 'A', 100, 9000], ['B', 'C', 'B', 100, 9500], ['C', 'A', 'C', 100, 8000]]));
        // B et C à égalité : B a battu C.
        $this->assertSame('ABCD', $this->rank([
            ['A', 'B', 'A', 100, 1], ['A', 'C', 'A', 100, 1], ['A', 'D', 'A', 100, 1], ['B', 'C', 'B', 100, 9000], ['B', 'D', 'D', 10, 1], ['C', 'D', 'C', 100, 1],
        ]));
    }

    public function test_a_full_tie_goes_to_the_lighter_athlete(): void
    {
        $this->assertSame('BA', $this->rank([['A', 'B', null, 0, 0]], ['A' => 72.9, 'B' => 71.5]));
    }
}
