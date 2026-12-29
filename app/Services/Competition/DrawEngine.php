<?php

namespace App\Services\Competition;

use App\Enums\ContestPhase;
use App\Enums\DrawFormat;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Algorithme de tirage (conception, chapitre 08), sans base de données : les mêmes engagés, critères et graine
 * donnent toujours le même tableau. Un changement de calcul prend un nouveau numéro de VERSION : les tirages déjà
 * publiés gardent le leur et restent vérifiables.
 *
 * @phpstan-type Entrant array{entry_id: string, club_id: string, region_id: string, seed: ?int}
 * @phpstan-type Side array{entry?: string, from?: string}|null
 */
class DrawEngine
{
    public const MAX_ENTRANTS = 128;

    /** 2 : les repêchages passent avant les demi-finales, comme sur les feuilles officielles de la fédération. */
    public const VERSION = 2;

    /** Au plus cinq athlètes par poule avant un tableau. */
    private const GROUP_SIZE = 5;

    /** @var list<array<string, mixed>> */
    private array $contests = [];

    /** @var list<array{type: string, id: string, count: int, round: ?int}> */
    private array $clashes = [];

    /**
     * @param  list<Entrant>  $entrants
     * @param  array{format: ?string, pool_max: int, groups_max: ?int, seeds: int, separate_clubs: bool, separate_regions: bool, version?: int}  $settings
     * @return array{format: DrawFormat, contests: list<array<string, mixed>>, clashes: list<array{type: string, id: string, count: int, round: ?int}>}
     */
    public function run(array $entrants, array $settings, string $seed): array
    {
        [$this->contests, $this->clashes] = [[], []];
        // L'ordre d'arrivée des lignes ne doit pas compter.
        usort($entrants, fn (array $a, array $b): int => $a['entry_id'] <=> $b['entry_id']);
        $random = new Randomizer(new Xoshiro256StarStar(hash('sha256', $seed, true)));
        $format = $this->format(count($entrants), $settings);

        match ($format) {
            DrawFormat::Walkover => $this->contest(ContestPhase::Bracket, 2, 1, ['entry' => $entrants[0]['entry_id']], null),
            DrawFormat::Pool => $this->roundRobin('A', array_column($random->shuffleArray($entrants), 'entry_id')),
            DrawFormat::Groups => $this->groups($entrants, $settings, $random),
            DrawFormat::Elimination => $this->elimination($entrants, $settings, $random),
        };

        return ['format' => $format, 'contests' => $this->numbered($settings['version'] ?? 1), 'clashes' => $this->clashes];
    }

    /** @param array<string, mixed> $settings */
    public function format(int $count, array $settings): DrawFormat
    {
        return match (true) {
            $count === 1 => DrawFormat::Walkover,
            ($settings['format'] ?? null) !== null => DrawFormat::from($settings['format']),
            $count <= $settings['pool_max'] => DrawFormat::Pool,
            $count <= ($settings['groups_max'] ?? 0) && $count >= DrawFormat::Groups->minimum() => DrawFormat::Groups,
            default => DrawFormat::Elimination,
        };
    }

    /**
     * @param  list<Entrant>  $entrants
     * @param  array<string, mixed>  $settings
     */
    private function elimination(array $entrants, array $settings, Randomizer $random): void
    {
        $count = count($entrants);
        $rounds = (int) ceil(log($count, 2));
        // Ligne du tableau => rang théorique : 1 et 2 dans deux moitiés, 1 à 4 dans quatre quarts.
        $ranks = $this->seedLines($rounds);
        $lineOf = array_flip($ranks);
        $fixed = [];

        foreach ($entrants as $index => $entrant) {
            if ($entrant['seed'] !== null) {
                $fixed[$index] = $lineOf[$entrant['seed']];
            }
        }

        // Les rangs sans athlète sont les exempts : ils font face aux premiers rangs, donc aux têtes de série.
        $free = array_keys(array_filter($ranks, fn (int $rank): bool => $rank <= $count && ! in_array($rank, array_column($entrants, 'seed'), true)));
        $lines = $this->place($entrants, $fixed, $free, $settings, $random, function (int $a, int $b) use ($rounds): int {
            for ($round = 1; $a >> $round !== $b >> $round; $round++);

            return $rounds - $round;
        }, fn (int $level): int => 2 ** ($level + 1));

        $sides = array_fill(0, 2 ** $rounds, null);
        foreach ($lines as $index => $line) {
            $sides[$line] = ['entry' => $entrants[$index]['entry_id']];
        }

        $this->bracket($sides, repechage: true);
    }

    /**
     * Les deux premiers de chaque poule vont en tableau, dans deux moitiés différentes.
     *
     * @param  list<Entrant>  $entrants
     * @param  array<string, mixed>  $settings
     */
    private function groups(array $entrants, array $settings, Randomizer $random): void
    {
        $count = count($entrants);
        for ($pools = 2; $count > $pools * self::GROUP_SIZE; $pools *= 2);

        $free = [];
        foreach (range(0, $pools - 1) as $pool) {
            foreach (range(0, intdiv($count, $pools) + ($pool < $count % $pools ? 1 : 0) - 1) as $place) {
                $free[] = $pool * 100 + $place;
            }
        }

        // Têtes de série en serpentin : A, B, B, A…
        $fixed = [];
        $seeded = array_filter($entrants, fn (array $entrant): bool => $entrant['seed'] !== null);
        uasort($seeded, fn (array $a, array $b): int => $a['seed'] <=> $b['seed']);
        foreach ($seeded as $index => $entrant) {
            $rank = $entrant['seed'] - 1;
            $pool = intdiv($rank, $pools) % 2 === 0 ? $rank % $pools : $pools - 1 - $rank % $pools;
            $inPool = array_filter($free, fn (int $slot): bool => intdiv($slot, 100) === $pool);
            $slot = $inPool === [] ? min($free) : min($inPool);
            $fixed[$index] = $slot;
            $free = array_values(array_diff($free, [$slot]));
        }

        $slots = $this->place($entrants, $fixed, $free, $settings, $random, fn (int $a, int $b): int => intdiv($a, 100) === intdiv($b, 100) ? 1 : 0, fn (): null => null);
        asort($slots);
        $members = [];
        foreach ($slots as $index => $slot) {
            $members[intdiv($slot, 100)][] = $entrants[$index]['entry_id'];
        }
        foreach ($members as $pool => $ids) {
            $this->roundRobin($this->letter($pool), $random->shuffleArray($ids));
        }

        [$top, $bottom] = [[], []];
        for ($pool = 0; $pool < $pools; $pool += 2) {
            [$a, $b] = [$this->letter($pool), $this->letter($pool + 1)];
            array_push($top, ['from' => "pool:{$a}:1"], ['from' => "pool:{$b}:2"]);
            array_push($bottom, ['from' => "pool:{$b}:1"], ['from' => "pool:{$a}:2"]);
        }
        $this->bracket([...$top, ...$bottom], repechage: false);
    }

    /** Chacun rencontre tous les autres, une fois par tour au plus. @param list<string> $ids */
    private function roundRobin(string $pool, array $ids): void
    {
        $circle = count($ids) % 2 === 0 ? $ids : [...$ids, null];
        $size = count($circle);

        for ($round = 1; $round < $size; $round++) {
            $position = 0;
            for ($i = 0; $i < $size / 2; $i++) {
                [$white, $blue] = [$circle[$i], $circle[$size - 1 - $i]];
                if ($white !== null && $blue !== null) {
                    // Le premier garde sa place dans le cercle : on alterne sa couleur.
                    [$white, $blue] = $i === 0 && $round % 2 === 0 ? [$blue, $white] : [$white, $blue];
                    $this->contest(ContestPhase::Pool, $round, ++$position, ['entry' => $white], ['entry' => $blue], $pool);
                }
            }
            $circle = [$circle[0], $circle[$size - 1], ...array_slice($circle, 1, $size - 2)];
        }
    }

    /** @param list<Side> $sides une ligne par place, dans l'ordre du tableau */
    private function bracket(array $sides, bool $repechage): void
    {
        $losers = [];

        for ($round = count($sides); $round >= 2; $round = intdiv($round, 2)) {
            $winners = [];
            foreach (array_chunk($sides, 2) as $i => [$white, $blue]) {
                [$winners[], $losers[$round][]] = $this->contest(ContestPhase::Bracket, $round, $i + 1, $white, $blue);
            }
            $sides = $winners;
        }

        if (! isset($losers[4])) {
            return;
        }

        // Les battus des quarts d'une moitié se rencontrent, puis le vainqueur affronte le demi-finaliste battu de l'autre.
        $quarters = $repechage ? ($losers[8] ?? []) : [];
        foreach ([0, 1] as $half) {
            $survivor = $quarters === [] ? null
                : $this->contest(ContestPhase::Repechage, 1, $half + 1, $quarters[2 * $half], $quarters[2 * $half + 1])[0];
            $this->contest(ContestPhase::Bronze, 1, $half + 1, $survivor, $losers[4][$quarters === [] ? $half : 1 - $half]);
        }
    }

    /**
     * Ajoute un combat. Un combattant seul passe sans combattre : la suite du tableau le désigne directement.
     *
     * @param  Side  $white
     * @param  Side  $blue
     * @return array{Side, Side} vainqueur et perdant
     */
    private function contest(ContestPhase $phase, int $round, int $position, ?array $white, ?array $blue, ?string $pool = null): array
    {
        if ($white === null && $blue === null) {
            return [null, null];
        }

        $bye = $white === null || $blue === null;

        if ($bye) {
            [$white, $blue] = [$white ?? $blue, null];
        }

        // Un repêchage sans adversaire n'est ni un combat ni un résultat.
        if (! $bye || $phase !== ContestPhase::Repechage) {
            $key = count($this->contests);
            $this->contests[] = ['phase' => $phase, 'pool' => $pool, 'round' => $round, 'position' => $position, 'white' => $white, 'blue' => $blue, 'bye' => $bye];
        }

        return $bye ? [$white, null] : [['from' => "winner:#{$key}"], ['from' => "loser:#{$key}"]];
    }

    /** Numérote les combats dans leur ordre : poules, tours, repêchages, demi-finales, bronzes, finale. @return list<array<string, mixed>> */
    private function numbered(int $version): array
    {
        $order = fn (array $contest): array => match ($contest['phase']) {
            ContestPhase::Pool => [0, $contest['round'], $contest['pool'], $contest['position']],
            ContestPhase::Bracket => [match (true) {
                $contest['round'] === 2 => 5,
                $contest['round'] === 4 && $version >= 2 => 3,
                default => 1,
            }, -$contest['round'], '', $contest['position']],
            ContestPhase::Repechage => [2, 0, '', $contest['position']],
            ContestPhase::Bronze => [4, 0, '', $contest['position']],
        };
        $contests = $this->contests;
        uasort($contests, fn (array $a, array $b): int => $order($a) <=> $order($b));
        [$numbers, $number] = [[], 0];
        foreach ($contests as $key => $contest) {
            $numbers["#{$key}"] = $contest['bye'] ? null : ++$number;
        }
        $from = fn (?array $side): ?string => isset($side['from']) ? preg_replace_callback('/#\d+/', fn (array $match): string => (string) $numbers[$match[0]], $side['from']) : null;

        return array_values(array_map(fn (array $contest, int $key): array => [
            'number' => $numbers["#{$key}"], 'phase' => $contest['phase']->value, 'pool' => $contest['pool'], 'round' => $contest['round'], 'position' => $contest['position'],
            'white' => $contest['white']['entry'] ?? null, 'blue' => $contest['blue']['entry'] ?? null,
            'white_from' => $from($contest['white']), 'blue_from' => $from($contest['blue']), 'bye' => $contest['bye'],
        ], $contests, array_keys($contests)));
    }

    /** Ordre classique des têtes de série : 1, 8, 5, 4, 3, 6, 7, 2 pour huit places. @return list<int> */
    private function seedLines(int $rounds): array
    {
        $lines = [1];
        for ($round = 1; $round <= $rounds; $round++) {
            $next = [];
            foreach ($lines as $i => $rank) {
                $pair = [$rank, 2 ** $round + 1 - $rank];
                array_push($next, ...($i % 2 === 0 ? $pair : array_reverse($pair)));
            }
            $lines = $next;
        }

        return $lines;
    }

    /**
     * Place les athlètes au hasard, loin de leurs coéquipiers, puis échange deux places tant que cela retarde une rencontre.
     *
     * @param  list<Entrant>  $entrants
     * @param  array<int, int>  $fixed  athlète => place des têtes de série
     * @param  list<int>  $free
     * @param  array<string, mixed>  $settings
     * @param  callable(int, int): int  $level  0 : pas de rencontre précoce ; plus c'est grand, plus elle est tôt
     * @param  callable(int): ?int  $roundOf  tour affiché pour un niveau
     * @return array<int, int> athlète => place
     */
    private function place(array $entrants, array $fixed, array $free, array $settings, Randomizer $random, callable $level, callable $roundOf): array
    {
        // Le club passe avant la région.
        $criteria = array_keys(array_filter(['club' => $settings['separate_clubs'], 'region' => $settings['separate_regions']]));
        $mates = [];
        foreach ($criteria as $criterion) {
            foreach ($entrants as $index => $entrant) {
                $mates[$criterion][$entrant["{$criterion}_id"]][] = $index;
            }
        }

        $slots = $fixed;
        // Une rencontre plus tôt pèse plus que toutes celles d'un tour plus tardif réunies.
        $cost = function (string $criterion, int $index, int $slot) use (&$slots, $entrants, $mates, $level): int {
            $sum = 0;
            foreach ($mates[$criterion][$entrants[$index]["{$criterion}_id"]] as $mate) {
                if ($mate !== $index && isset($slots[$mate]) && ($value = $level($slot, $slots[$mate])) > 0) {
                    $sum += self::MAX_ENTRANTS ** ($value - 1);
                }
            }

            return $sum;
        };
        $costs = fn (int $index, int $slot): array => array_map(fn (string $criterion): int => $cost($criterion, $index, $slot), $criteria);

        $others = $random->shuffleArray(array_values(array_diff(array_keys($entrants), array_keys($fixed))));
        // Les clubs les plus nombreux d'abord ; le tri garde l'ordre tiré au sort entre deux clubs égaux.
        $weight = fn (int $index): array => array_map(fn (string $criterion): int => count($mates[$criterion][$entrants[$index]["{$criterion}_id"]]), $criteria);
        usort($others, fn (int $a, int $b): int => $weight($b) <=> $weight($a));
        $free = $random->shuffleArray($free);

        foreach ($others as $index) {
            $best = null;
            foreach ($free as $key => $slot) {
                $value = $costs($index, $slot);
                if ($best === null || $value < $best[0]) {
                    $best = [$value, $key];
                }
            }
            $slots[$index] = $free[$best[1]];
            unset($free[$best[1]]);
        }

        do {
            $improved = false;
            foreach ($others as $i => $a) {
                foreach (array_slice($others, $i + 1) as $b) {
                    [$slotA, $slotB] = [$slots[$a], $slots[$b]];
                    $gain = array_map(fn (string $criterion): int => $entrants[$a]["{$criterion}_id"] === $entrants[$b]["{$criterion}_id"] ? 0
                        : $cost($criterion, $a, $slotB) + $cost($criterion, $b, $slotA) - $cost($criterion, $a, $slotA) - $cost($criterion, $b, $slotB), $criteria);
                    if ($gain < array_fill(0, count($criteria), 0)) {
                        [$slots[$a], $slots[$b]] = [$slotB, $slotA];
                        $improved = true;
                    }
                }
            }
        } while ($improved);

        foreach ($criteria as $criterion) {
            foreach ($mates[$criterion] as $id => $group) {
                $worst = 0;
                foreach ($group as $i => $a) {
                    foreach (array_slice($group, $i + 1) as $b) {
                        $worst = max($worst, $level($slots[$a], $slots[$b]));
                    }
                }
                if ($worst > 0) {
                    $this->clashes[] = ['type' => $criterion, 'id' => (string) $id, 'count' => count($group), 'round' => $roundOf($worst)];
                }
            }
        }

        return $slots;
    }

    private function letter(int $pool): string
    {
        return $pool < 26 ? chr(65 + $pool) : 'A'.chr(65 + $pool - 26);
    }
}
