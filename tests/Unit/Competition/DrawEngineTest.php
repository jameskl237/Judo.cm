<?php

namespace Tests\Unit\Competition;

use App\Enums\DrawFormat;
use App\Services\Competition\DrawEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Algorithme de tirage (CMP-01 à CMP-03, conception, chapitre 08). */
class DrawEngineTest extends TestCase
{
    private const SETTINGS = ['format' => null, 'pool_max' => 5, 'groups_max' => null, 'seeds' => 8, 'separate_clubs' => true, 'separate_regions' => false];

    /**
     * @param  array<int, string>  $clubs  numéro d'athlète => club ; sinon un club chacun
     * @param  array<int, string>  $regions
     * @return list<array<string, mixed>>
     */
    private function entrants(int $count, int $seeds = 0, array $clubs = [], array $regions = []): array
    {
        return array_map(fn (int $n): array => [
            'entry_id' => sprintf('e%03d', $n), 'club_id' => $clubs[$n] ?? "club-$n", 'region_id' => $regions[$n] ?? 'r', 'seed' => $n <= $seeds ? $n : null,
        ], range(1, $count));
    }

    /** @param array<string, mixed> $settings */
    private function draw(array $entrants, array $settings = [], string $seed = 'graine'): array
    {
        return (new DrawEngine)->run($entrants, [...self::SETTINGS, ...$settings], $seed);
    }

    /** Ligne de chaque athlète, d'après le premier tour. @return array<string, int> */
    private function lines(array $draw): array
    {
        $size = max(array_column(array_filter($draw['contests'], fn ($c) => $c['phase'] === 'bracket'), 'round'));
        $lines = [];
        foreach ($draw['contests'] as $c) {
            if ($c['phase'] === 'bracket' && $c['round'] === $size) {
                $lines[$c['white']] = 2 * $c['position'] - 2;
                if ($c['blue']) {
                    $lines[$c['blue']] = 2 * $c['position'] - 1;
                }
            }
        }

        return $lines;
    }

    /** Joue tout le tableau : rend le podium et le nombre de combats de chacun. */
    private function play(array $draw, callable $winner): array
    {
        [$results, $fights, $bronzes, $champion] = [[], [], [], null];
        $side = function (?string $id, ?string $from) use (&$results): ?string {
            return $id ?? ($from === null ? null : $results[$from]);
        };
        foreach ($draw['contests'] as $c) {
            // Les exempts se résolvent d'eux-mêmes ; les autres combats se lisent dans l'ordre de leur numéro.
            [$white, $blue] = [$side($c['white'], $c['white_from']), $side($c['blue'], $c['blue_from'])];
            $this->assertNotNull($white);
            if ($c['bye']) {
                $this->assertNull($blue);
                $won = $white;
            } else {
                $this->assertNotNull($blue);
                $this->assertNotSame($white, $blue);
                $won = $winner($white, $blue);
                $results["winner:{$c['number']}"] = $won;
                $results["loser:{$c['number']}"] = $won === $white ? $blue : $white;
                foreach ([$white, $blue] as $id) {
                    $fights[$id] = ($fights[$id] ?? 0) + 1;
                }
            }
            if ($c['phase'] === 'bronze') {
                $bronzes[] = $won;
            }
            if ($c['phase'] === 'bracket' && $c['round'] === 2) {
                $champion = $won;
                $second = $won === $white ? $blue : $white;
            }
        }

        return [$champion, $second ?? null, $bronzes, $fights];
    }

    public function test_the_same_seed_always_gives_the_same_draw(): void
    {
        $entrants = $this->entrants(13, 4);
        $first = $this->draw($entrants);
        shuffle($entrants);
        $this->assertSame($first, $this->draw($entrants));
        $this->assertNotSame($first, $this->draw($entrants, seed: 'autre'));
        // Valeur fixe : ce calcul ne change pas sans rendre invérifiables les tirages publiés.
        $this->assertSame('3a7672e1a2bef40dedee2124701b5d644dba8b414b49e8a5e6886fa50b901a41', hash('sha256', json_encode($first)));
    }

    public function test_the_number_of_entrants_chooses_the_format(): void
    {
        foreach ([1 => DrawFormat::Walkover, 2 => DrawFormat::Pool, 5 => DrawFormat::Pool, 6 => DrawFormat::Elimination, 40 => DrawFormat::Elimination] as $count => $format) {
            $this->assertSame($format, $this->draw($this->entrants($count))['format'], "$count engagés");
        }
        $this->assertSame(DrawFormat::Groups, $this->draw($this->entrants(12), ['groups_max' => 16])['format']);
        $this->assertSame(DrawFormat::Elimination, $this->draw($this->entrants(17), ['groups_max' => 16])['format']);
        $this->assertSame(DrawFormat::Elimination, $this->draw($this->entrants(4), ['format' => 'elimination'])['format']);
    }

    public function test_in_a_pool_everyone_meets_everyone_once_and_rests_between_rounds(): void
    {
        foreach (range(2, 8) as $count) {
            $contests = $this->draw($this->entrants($count), ['pool_max' => 8])['contests'];
            $pairs = array_map(function ($c) {
                $pair = [$c['white'], $c['blue']];
                sort($pair);

                return implode('-', $pair);
            }, $contests);
            $this->assertCount($count * ($count - 1) / 2, array_unique($pairs));
            $this->assertCount(count($pairs), array_unique($pairs));
            foreach (array_unique(array_column($contests, 'round')) as $round) {
                $people = array_merge(...array_map(fn ($c) => [$c['white'], $c['blue']], array_filter($contests, fn ($c) => $c['round'] === $round)));
                $this->assertSame(count($people), count(array_unique($people)));
            }
        }
    }

    public function test_every_size_of_bracket_can_be_played_to_the_end(): void
    {
        foreach (range(2, 70) as $count) {
            foreach ([0, 4, 8] as $seeds) {
                $draw = $this->draw($this->entrants($count, min($seeds, $count)), ['format' => 'elimination'], "g$count");
                $this->assertCount($count, $this->lines($draw));
                [$champion, $second, $bronzes] = $this->play($draw, fn ($a, $b) => max($a, $b));
                $this->assertSame(sprintf('e%03d', $count), $champion, "$count engagés");
                $podium = [$champion, $second, ...$bronzes];
                $this->assertCount(match (true) {
                    $count >= 4 => 4, default => $count
                }, array_unique($podium), "$count engagés");
                $this->assertCount(count($podium), array_unique($podium));
                $this->assertSame(range(1, count(array_filter(array_column($draw['contests'], 'number')))), array_values(array_filter(array_column($draw['contests'], 'number'))));
            }
        }
    }

    public function test_the_eight_athlete_bracket_follows_the_mockup(): void
    {
        $contests = array_column($this->draw($this->entrants(8, 8))['contests'], null, 'number');
        $pairs = fn (int ...$n) => array_map(fn ($i) => [$contests[$i]['white'], $contests[$i]['blue']], $n);
        $this->assertSame([['e001', 'e008'], ['e005', 'e004'], ['e003', 'e006'], ['e007', 'e002']], $pairs(1, 2, 3, 4));
        $from = fn (int $n) => [$contests[$n]['phase'], $contests[$n]['round'], $contests[$n]['white_from'], $contests[$n]['blue_from']];
        $this->assertSame(['bracket', 4, 'winner:1', 'winner:2'], $from(5));
        $this->assertSame(['bracket', 4, 'winner:3', 'winner:4'], $from(6));
        $this->assertSame(['repechage', 1, 'loser:1', 'loser:2'], $from(7));
        $this->assertSame(['repechage', 1, 'loser:3', 'loser:4'], $from(8));
        // Le vainqueur du repêchage affronte le demi-finaliste battu de l'autre moitié.
        $this->assertSame(['bronze', 1, 'winner:7', 'loser:6'], $from(9));
        $this->assertSame(['bronze', 1, 'winner:8', 'loser:5'], $from(10));
        $this->assertSame(['bracket', 2, 'winner:5', 'winner:6'], $from(11));
    }

    public function test_new_draws_play_the_repechage_before_the_semi_finals(): void
    {
        $draw = $this->draw($this->entrants(8, 8), ['version' => 2]);
        $contests = array_column($draw['contests'], null, 'number');
        $this->assertSame(['repechage', 'repechage', 'bracket', 'bracket', 'bronze', 'bronze', 'bracket'], array_map(fn (int $n) => $contests[$n]['phase'], range(5, 11)));
        // Comme sur la feuille officielle : le repêché de la première moitié affronte le perdant de la seconde demi-finale.
        $this->assertSame(['winner:5', 'loser:8'], [$contests[9]['white_from'], $contests[9]['blue_from']]);
        $this->play($draw, fn ($a, $b) => max($a, $b));
        $this->assertSame('850a3fa27b8641b9cfec31adb62554d4bd4418d92ed1ce9a9a1dc26e943c1618', hash('sha256', json_encode($draw)));
    }

    public function test_seeds_are_kept_apart_and_get_the_byes_first(): void
    {
        foreach (range(9, 33) as $count) {
            $draw = $this->draw($this->entrants($count, 8), seed: "g$count");
            $lines = $this->lines($draw);
            $size = 2 ** (int) ceil(log($count, 2));
            $zone = fn (int $seed, int $zones) => intdiv($lines[sprintf('e%03d', $seed)], $size / $zones);
            $this->assertNotSame($zone(1, 2), $zone(2, 2));
            $this->assertCount(4, array_unique(array_map(fn ($s) => $zone($s, 4), range(1, 4))));
            $this->assertCount(8, array_unique(array_map(fn ($s) => $zone($s, 8), range(1, 8))));
            $byes = array_column(array_filter($draw['contests'], fn ($c) => $c['bye'] && $c['round'] === $size), 'white');
            $this->assertCount($size - $count, $byes);
            foreach (range(1, min(8, $size - $count) ?: 1) as $seed) {
                $this->assertTrue($size === $count || in_array(sprintf('e%03d', $seed), $byes, true), "$count engagés, tête $seed");
            }
        }
    }

    /** @return array<string, array{int, int}> */
    public static function clubSizes(): array
    {
        return ['8 en paires' => [8, 2], '16 par quatre' => [16, 4], '24 par trois' => [24, 3], '32 par quatre' => [32, 4], '30 par cinq' => [30, 5], '64 par huit' => [64, 8]];
    }

    #[DataProvider('clubSizes')]
    public function test_teammates_are_spread_as_far_as_possible(int $count, int $perClub): void
    {
        $clubs = [];
        foreach (range(1, $count) as $n) {
            $clubs[$n] = 'club-'.intdiv($n - 1, $perClub);
        }
        $size = 2 ** (int) ceil(log($count, 2));
        foreach (range(1, 15) as $seed) {
            $draw = $this->draw($this->entrants($count, 0, $clubs), seed: "g$seed");
            $lines = $this->lines($draw);
            foreach (array_unique($clubs) as $club) {
                $own = array_map(fn ($n) => $lines[sprintf('e%03d', $n)], array_keys($clubs, $club, true));
                for ($zones = 2; $zones <= $size / 2; $zones *= 2) {
                    $fullest = max(array_count_values(array_map(fn ($line) => intdiv($line, $size / $zones), $own)));
                    $this->assertSame((int) ceil($perClub / $zones), $fullest, "$club, $zones zones, graine $seed");
                }
            }
            $this->assertCount($perClub > 2 ? intdiv($count - 1, $perClub) + 1 : 0, $draw['clashes']);
        }
    }

    public function test_the_region_counts_only_when_asked_and_after_the_club(): void
    {
        $regions = array_map(fn ($n) => 'r'.($n % 4), array_combine(range(1, 8), range(1, 8)));
        $sameHalf = function (array $settings) use ($regions): int {
            $total = 0;
            foreach (range(1, 20) as $seed) {
                $lines = $this->lines($this->draw($this->entrants(8, 0, [], $regions), $settings, "g$seed"));
                foreach (range(1, 4) as $n) {
                    $total += intdiv($lines["e00$n"], 4) === intdiv($lines['e00'.($n + 4)], 4) ? 1 : 0;
                }
            }

            return $total;
        };
        $this->assertSame(0, $sameHalf(['separate_regions' => true]));
        $this->assertGreaterThan(0, $sameHalf([]));
    }

    public function test_an_unavoidable_meeting_is_reported(): void
    {
        $draw = $this->draw($this->entrants(6, 0, array_fill(1, 6, 'club-a')));
        $this->assertSame([['type' => 'club', 'id' => 'club-a', 'count' => 6, 'round' => 8]], $draw['clashes']);
        $this->assertSame([], $this->draw($this->entrants(6, 0, array_fill(1, 6, 'club-a')), ['separate_clubs' => false])['clashes']);
    }

    public function test_pools_send_their_two_best_to_opposite_halves(): void
    {
        foreach ([6 => 2, 10 => 2, 11 => 4, 20 => 4, 21 => 8, 40 => 8] as $count => $pools) {
            $draw = $this->draw($this->entrants($count, 4), ['format' => 'groups']);
            $members = [];
            foreach ($draw['contests'] as $c) {
                if ($c['phase'] === 'pool') {
                    $members[$c['pool']][$c['white']] = $members[$c['pool']][$c['blue']] = true;
                }
            }
            $sizes = array_map('count', $members);
            $this->assertCount($pools, $sizes);
            $this->assertSame($count, array_sum($sizes));
            $this->assertLessThanOrEqual(1, max($sizes) - min($sizes));
            $firsts = array_filter($draw['contests'], fn ($c) => $c['phase'] === 'bracket' && $c['round'] === 2 * $pools);
            $half = [];
            foreach ($firsts as $c) {
                foreach ([$c['white_from'], $c['blue_from']] as $from) {
                    [, $pool, $rank] = explode(':', $from);
                    $half[$pool][$rank] = intdiv($c['position'] - 1, $pools / 2);
                }
            }
            $this->assertCount($pools, $half);
            foreach ($half as $ranks) {
                $this->assertNotSame($ranks[1], $ranks[2]);
            }
            $this->assertCount(2, array_filter($draw['contests'], fn ($c) => $c['phase'] === 'bronze' && $c['bye']));
        }
        // Têtes 1 et 2 dans deux poules, coéquipiers aussi.
        $draw = $this->draw($this->entrants(8, 2, [3 => 'x', 4 => 'x', 5 => 'y', 6 => 'y']), ['format' => 'groups']);
        $this->assertSame([], $draw['clashes']);
    }
}
