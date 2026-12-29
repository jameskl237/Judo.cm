<?php

namespace App\Services\Competition;

/**
 * Affectation des arbitres (CMP-08), sans base de données : jamais du club d'un combattant, jamais deux combats
 * en même temps, et le travail partagé entre tous.
 *
 * @phpstan-type Row array{id: string, start: int, end: int, tatami: int, clubs: list<string>, possible: list<string>}
 * @phpstan-type Places array<string, array<int, string>> combat => place => arbitre
 */
class RefereeEngine
{
    public const SAME_CLUB = 'club';

    public const BUSY = 'busy';

    /** @var array<string, Row> */
    private array $contests = [];

    /** @var array<string, list<string>> arbitre => ses clubs */
    private array $referees = [];

    /** @var Places */
    private array $places = [];

    /** @var array<string, array<string, int>> arbitre => combat => place */
    private array $duties = [];

    /** obstacles() ne compte pas contre un arbitre la place qu'il a déjà sur ce combat. */
    private bool $ignoreOwn = false;

    /**
     * Garde les places valables, libère les autres et complète. Une place que personne ne peut tenir reste vide.
     *
     * @param  list<Row>  $contests
     * @param  array<string, list<string>>  $referees
     * @param  Places  $places
     * @return Places
     */
    public function complete(array $contests, array $referees, array $places, int $count): array
    {
        $this->load($contests, $referees, []);
        usort($contests, fn (array $a, array $b): int => [$a['start'], $a['tatami']] <=> [$b['start'], $b['tatami']]);

        foreach ($contests as $contest) {
            foreach ($places[$contest['id']] ?? [] as $position => $referee) {
                if ($position <= $count && $this->obstacle($referee, $contest['id']) === null) {
                    $this->put($contest['id'], $position, $referee);
                }
            }
        }

        foreach ($contests as $contest) {
            for ($position = 1; $position <= $count; $position++) {
                if (! isset($this->places[$contest['id']][$position])) {
                    $this->fill($contest['id'], $position);
                }
            }
        }

        return $this->places;
    }

    /**
     * Ce qui empêche chaque arbitre de tenir un combat, hors de la place qu'il y a déjà.
     *
     * @param  list<Row>  $contests
     * @param  array<string, list<string>>  $referees
     * @param  Places  $places
     * @return array<string, array<string, string>> combat => arbitre => SAME_CLUB ou BUSY
     */
    public function obstacles(array $contests, array $referees, array $places): array
    {
        $this->load($contests, $referees, $places);
        $found = [];
        foreach ($this->contests as $id => $contest) {
            foreach (array_keys($referees) as $referee) {
                if ($obstacle = $this->obstacle((string) $referee, $id)) {
                    $found[$id][$referee] = $obstacle;
                }
            }
        }

        return $found;
    }

    private function fill(string $id, int $position): void
    {
        $free = $this->best($id, $position);

        if ($free !== null) {
            $this->put($id, $position, $free);

            return;
        }

        // Personne de libre : un arbitre pris au même moment vient ici si un autre peut le remplacer là-bas.
        foreach (array_keys($this->referees) as $referee) {
            $overlaps = $this->overlaps((string) $referee, $id);
            if (count($overlaps) !== 1 || $overlaps[0] === $id || $this->sharesClub((string) $referee, $id)) {
                continue;
            }
            [$other, $place] = [$overlaps[0], $this->duties[$referee][$overlaps[0]]];
            $substitute = $this->best($other, $place);
            if ($substitute !== null) {
                unset($this->duties[$referee][$other]);
                $this->put($other, $place, $substitute);
                $this->put($id, $position, (string) $referee);

                return;
            }
        }
    }

    /** D'abord loin des clubs qui peuvent se qualifier, puis le moins sollicité, puis celui déjà sur ce tatami. */
    private function best(string $id, int $position): ?string
    {
        $best = null;
        foreach ($this->referees as $referee => $clubs) {
            if ($this->obstacle((string) $referee, $id) !== null) {
                continue;
            }
            $duties = $this->duties[$referee] ?? [];
            $tatamis = array_map(fn (string $other): int => $this->contests[$other]['tatami'], array_keys($duties));
            $key = [
                array_intersect($clubs, $this->contests[$id]['possible']) === [] ? 0 : 1, count($duties), count(array_keys($duties, $position, true)),
                $tatamis === [] || end($tatamis) === $this->contests[$id]['tatami'] ? 0 : 1, (string) $referee,
            ];
            if ($best === null || $key < $best) {
                $best = $key;
            }
        }

        return $best === null ? null : end($best);
    }

    private function obstacle(string $referee, string $id): ?string
    {
        return match (true) {
            ! isset($this->referees[$referee]) || $this->sharesClub($referee, $id) => self::SAME_CLUB,
            $this->overlaps($referee, $id) !== [] => self::BUSY,
            default => null,
        };
    }

    private function sharesClub(string $referee, string $id): bool
    {
        return array_intersect($this->referees[$referee], $this->contests[$id]['clubs']) !== [];
    }

    /** @return list<string> les combats de cet arbitre au même moment */
    private function overlaps(string $referee, string $id): array
    {
        $contest = $this->contests[$id];

        return array_values(array_filter(array_keys($this->duties[$referee] ?? []), fn (string $other): bool => ! ($this->ignoreOwn && $other === $id)
            && $this->contests[$other]['start'] < $contest['end'] && $contest['start'] < $this->contests[$other]['end']));
    }

    private function put(string $id, int $position, string $referee): void
    {
        $this->places[$id][$position] = $referee;
        $this->duties[$referee][$id] = $position;
    }

    /**
     * @param  list<Row>  $contests
     * @param  array<string, list<string>>  $referees
     * @param  Places  $places
     */
    private function load(array $contests, array $referees, array $places): void
    {
        [$this->contests, $this->referees, $this->places, $this->duties] = [array_column($contests, null, 'id'), $referees, [], []];
        $this->ignoreOwn = $places !== [];
        foreach ($places as $id => $row) {
            foreach ($row as $position => $referee) {
                $this->put((string) $id, $position, $referee);
            }
        }
    }
}
