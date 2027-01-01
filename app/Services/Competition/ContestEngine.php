<?php

namespace App\Services\Competition;

use App\Enums\ContestActionType as Action;
use App\Enums\WinReason;
use DomainException;

/**
 * Dynamique d'un combat (conception, chapitre 07), sans base de données : le journal des actions, rejoué, redonne
 * toujours le même état. Les temps sont en millisecondes. Les fins viennent des règles, jamais de l'opérateur (CMP-13).
 *
 * @phpstan-type Side array{ippon: int, waza_ari: int, yuko: int, shido: int, hansoku_make: int, forfeit: int}
 * @phpstan-type State array{at: int, started: bool, golden: bool, running: bool, frozen: bool, elapsed: int, regular: int, osaekomi: ?array{side: string, ms: int}, white: Side, blue: Side, decision: ?string, signal: ?array{type: string, at: int, golden: bool}, end: ?array{winner: ?string, reason: WinReason}}
 * @phpstan-type Rules array{duration_ms: int, golden_ms?: ?int, yuko_ms: int, waza_ari_ms: int, ippon_ms: int, waza_ari_for_ippon: int, shido_limit: int}
 */
class ContestEngine
{
    public const SIDES = ['white', 'blue'];

    /** @var State */
    private array $state;

    /** @var list<array{id: int, type: Action, before: State}> actions encore valables, avec l'état qui les précède */
    private array $history = [];

    private ?int $stoppedAt = null;

    /** @param Rules $rules */
    public function __construct(private array $rules)
    {
        $side = ['ippon' => 0, 'waza_ari' => 0, 'yuko' => 0, 'shido' => 0, 'hansoku_make' => 0, 'forfeit' => 0];
        $this->state = [
            'at' => 0, 'started' => false, 'golden' => false, 'running' => false, 'frozen' => false, 'elapsed' => 0, 'regular' => 0, 'osaekomi' => null, 'white' => $side, 'blue' => $side, 'decision' => null, 'signal' => null, 'end' => null,
        ];
    }

    /** @return State */
    public function state(): array
    {
        return $this->state;
    }

    /** L'instant où le temps s'est arrêté pour la dernière fois. */
    public function stoppedAt(): int
    {
        return $this->stoppedAt ?? $this->state['at'];
    }

    /** Arrête le temps à cet instant, s'il tourne encore : une décision corrigée ne relance pas un combat arrêté. */
    public function halt(int $at): void
    {
        $this->advance($at);

        if ($this->state['running']) {
            $this->stop();
            $this->stoppedAt = $this->state['at'];
            $this->settle();
        }
    }

    /** L'action que « annuler » retirerait. */
    public function lastId(): ?int
    {
        return $this->history === [] ? null : $this->history[array_key_last($this->history)]['id'];
    }

    /** Le temps passe jusqu'à cet instant : fin du temps ou immobilisation menée au bout. */
    public function advance(int $at): void
    {
        $from = $this->state['at'];
        $delta = max(0, $at - $from);
        $this->state['at'] = max($at, $this->state['at']);

        if (! $this->state['running']) {
            return;
        }

        $left = $this->limit() - $this->state['elapsed'];

        if ($this->state['osaekomi']) {
            // Une immobilisation commencée à temps se poursuit après la fin du temps (article 8.4).
            $step = min($delta, $this->holdLimit() - $this->state['osaekomi']['ms']);
            $this->state['osaekomi']['ms'] += $step;
            $this->state['elapsed'] += min($step, $left);
            if ($this->state['osaekomi']['ms'] >= $this->holdLimit()) {
                $this->state['signal'] = ['type' => 'hold', 'at' => $from + $step, 'golden' => $this->state['golden']];
                $this->release();
            }
        } else {
            $step = min($delta, $left);
            $this->state['elapsed'] += $step;
        }
        $this->settle($from + $step);

        if (! $this->state['running']) {
            $this->stoppedAt = $from + $step;
        }
    }

    /** @throws DomainException si l'action n'a pas de sens à cet instant */
    public function apply(int $id, Action $type, ?string $side, int $at): void
    {
        $this->advance($at);

        if ($type === Action::Undo) {
            $this->undo();

            return;
        }

        if ($problem = $this->obstacle($type, $side)) {
            throw new DomainException($problem);
        }

        $this->history[] = ['id' => $id, 'type' => $type, 'before' => $this->state];
        $this->state['started'] = true;
        $this->state['end'] = null;

        match (true) {
            $type === Action::Hajime => $this->state['running'] = true,
            $type === Action::Yoshi => [$this->state['running'], $this->state['frozen']] = [true, false],
            $type === Action::SonoMama => [$this->state['running'], $this->state['frozen']] = [false, true],
            $type === Action::Matte => $this->stop(),
            $type === Action::GoldenScore => $this->startGolden(),
            $type === Action::Osaekomi => $this->state['osaekomi'] = ['side' => $side, 'ms' => 0],
            $type === Action::Toketa => $this->release(),
            $type === Action::Decision => $this->state['decision'] = $side,
            default => $this->state[$side][$type->value]++,
        };
        $this->settle();

        if (! $this->state['running'] && end($this->history)['before']['running']) {
            $this->stoppedAt = $this->state['at'];
        }
    }

    /** Pourquoi cette action est impossible maintenant, ou null. */
    public function obstacle(Action $type, ?string $side = null): ?string
    {
        $state = $this->state;

        if ($type->isCorrection()) {
            return 'Une correction ne s\'enregistre pas comme une action de combat.';
        }

        if ($type === Action::Undo) {
            return $this->history === [] ? 'Aucune action à annuler.' : null;
        }

        if ($state['end']) {
            // Un score donné au signal compte encore ; et les deux combattants peuvent être disqualifiés ou forfaits.
            $late = $state['end']['reason'] === WinReason::Score && ! $state['golden'] && ($type->isScore() || $type->isFault());
            $both = $type->isFault() && $state['end']['winner'] === $side && in_array($state['end']['reason'], [WinReason::Penalties, WinReason::Forfeit], true)
                && ($type !== Action::Shido || $state[$side]['shido'] === $this->rules['shido_limit'] - 1);

            return $late || $both ? null : 'Le combat est terminé : confirmez le résultat, ou annulez la dernière action.';
        }

        if (! $state['started'] && ! in_array($type, [Action::Hajime, Action::GoldenScore, Action::Forfeit, Action::HansokuMake], true)) {
            return 'Le combat n\'a pas commencé : lancez-le avec hajime.';
        }

        $awaiting = $this->awaitsDecision();

        return match ($type) {
            Action::Decision => $awaiting ? null : 'Les arbitres ne désignent le vainqueur qu\'au bout du temps, à égalité.',
            Action::Hajime => match (true) {
                $awaiting => 'Le temps est écoulé, à égalité : les arbitres désignent le vainqueur.',
                $state['running'] => 'Le temps tourne déjà.',
                $state['frozen'] => 'Après sono-mama, le combat reprend avec yoshi.',
                default => null,
            },
            Action::Yoshi => $state['frozen'] ? null : 'Yoshi ne reprend qu\'un combat arrêté par sono-mama.',
            Action::Matte => $state['running'] || $state['frozen'] ? null : 'Le temps est déjà arrêté.',
            Action::SonoMama => $state['running'] ? null : 'Le temps est déjà arrêté.',
            Action::Osaekomi => match (true) {
                $state['osaekomi'] !== null => 'Une immobilisation est déjà en cours.',
                ! $state['running'] => 'L\'immobilisation se lance quand le temps tourne.',
                default => null,
            },
            Action::GoldenScore => match (true) {
                $state['golden'] => 'Le golden score a déjà commencé.',
                ($this->rules['golden_ms'] ?? null) === 0 => 'Cette catégorie se joue sans golden score.',
                $state['osaekomi'] !== null => 'Une immobilisation est déjà en cours.',
                $this->lead() !== 0 => 'Le golden score ne se joue qu\'à égalité.',
                default => null,
            },
            Action::Toketa => $state['osaekomi'] ? null : 'Aucune immobilisation en cours.',
            default => null,
        };
    }

    /** Ce que le public voit : l'immobilisation en cours donne déjà son score. @return Side */
    public function score(string $side): array
    {
        $score = $this->state[$side];
        $hold = $this->state['osaekomi'];

        if ($hold && $hold['side'] === $side && $value = $this->holdValue($hold['ms'])) {
            $score[$value]++;
        }

        return $score;
    }

    /** Millisecondes avant le prochain changement sans action : score d'immobilisation ou fin du temps. */
    public function nextChange(): ?int
    {
        if (! $this->state['running']) {
            return null;
        }

        if ($hold = $this->state['osaekomi']) {
            $steps = array_filter([$this->rules['yuko_ms'], $this->rules['waza_ari_ms'], $this->holdLimit()], fn (int $step): bool => $step > $hold['ms']);

            return min($steps) - $hold['ms'];
        }

        return $this->limit() === PHP_INT_MAX ? null : $this->limit() - $this->state['elapsed'];
    }

    /** Plus de temps à jouer et toujours à égalité : il reste la décision des arbitres (hantei). */
    public function awaitsDecision(): bool
    {
        return $this->state['end'] === null && $this->timeUp();
    }

    /**
     * Le signal sonore qui viendra si rien ne se passe (CMP-18) : fin de l'immobilisation ou fin du temps.
     *
     * @return array{type: string, at: int}|null
     */
    public function nextSignal(): ?array
    {
        ['running' => $running, 'osaekomi' => $hold, 'at' => $at, 'elapsed' => $elapsed] = $this->state;

        return match (true) {
            ! $running || ($hold === null && $this->limit() === PHP_INT_MAX) => null,
            $hold !== null => ['type' => 'hold', 'at' => $at + $this->holdLimit() - $hold['ms']],
            default => ['type' => 'time', 'at' => $at + $this->limit() - $elapsed],
        };
    }

    /** La fin du temps sonne une fois par période, et se tait si l'immobilisation vient de sonner au même instant. */
    private function ring(int $at): void
    {
        $last = $this->state['signal'];

        if ($last === null || $last['golden'] !== $this->state['golden'] || ($last['type'] === 'hold' && $last['at'] !== $at)) {
            $this->state['signal'] = ['type' => 'time', 'at' => $at, 'golden' => $this->state['golden']];
        }
    }

    /** Durée de la période en cours. Sans règle, le golden score n'a pas de limite. */
    private function limit(): int
    {
        return $this->state['golden'] ? $this->rules['golden_ms'] ?? PHP_INT_MAX : $this->rules['duration_ms'];
    }

    private function timeUp(): bool
    {
        return $this->state['osaekomi'] === null && $this->state['elapsed'] >= $this->limit();
    }

    /**
     * L'état d'avant la dernière action. Le temps de combat déjà passé reste compté, sauf si l'action annulée est un ordre
     * de temps : le chronomètre reprend alors là où elle l'a trouvé. Une fin annulée laisse le temps arrêté.
     */
    private function undo(): void
    {
        ['type' => $type, 'before' => $before] = array_pop($this->history) ?? throw new DomainException('Aucune action à annuler.');
        $now = $this->state;
        $this->state = [...$before, 'at' => $now['at']];

        if (! $type->isClock() && ! $before['end']) {
            $this->state['elapsed'] = $now['elapsed'];
            $this->state['golden'] = $now['golden'];
            $this->state['regular'] = $now['regular'];
            $this->state['running'] = $now['running'];
            // Le signal a déjà sonné ; après toketa annulé, le temps finira une autre fois.
            $this->state['signal'] = $type === Action::Toketa ? $before['signal'] : $now['signal'];
            if ($now['end'] && $before['osaekomi']) {
                $this->state['frozen'] = true;
            } elseif ($type !== Action::Toketa && $type !== Action::Osaekomi) {
                $this->state['osaekomi'] = $now['osaekomi'];
            }
        }
        $this->state['end'] = null;
        $this->settle();
    }

    /** Fins de combat, vérifiées après chaque changement (article 13). $at : l'instant du changement, s'il est déjà passé. */
    private function settle(?int $at = null): void
    {
        $out = array_filter(self::SIDES, fn (string $side): bool => $this->state[$side]['hansoku_make'] || $this->state[$side]['forfeit'] || $this->state[$side]['shido'] >= $this->rules['shido_limit']);

        if ($out) {
            $loser = $this->state[reset($out)];
            $reason = $loser['hansoku_make'] || $loser['shido'] >= $this->rules['shido_limit'] ? WinReason::Penalties : WinReason::Forfeit;
            $this->finish(count($out) === 2 ? null : (reset($out) === 'white' ? 'blue' : 'white'), $reason);

            return;
        }

        foreach (self::SIDES as $side) {
            if ($this->state[$side]['ippon'] || $this->state[$side]['waza_ari'] >= $this->rules['waza_ari_for_ippon']) {
                $this->finish($side, $this->state[$side]['ippon'] ? WinReason::Ippon : WinReason::TwoWazaAri);

                return;
            }
        }

        $lead = $this->lead();
        $timeUp = $this->timeUp();

        if ($timeUp) {
            $this->ring($at ?? $this->state['at']);
        }

        if ($lead !== 0 && ($timeUp || $this->state['golden'])) {
            $this->finish($lead > 0 ? 'white' : 'blue', WinReason::Score);
        } elseif ($timeUp && $this->state['decision']) {
            $this->finish($this->state['decision'], WinReason::Decision);
        } elseif ($timeUp) {
            if (! $this->state['golden'] && ($this->rules['golden_ms'] ?? null) !== 0) {
                $this->startGolden();
            } else {
                [$this->state['running'], $this->state['frozen']] = [false, false];
            }
        }
    }

    /** Qui mène : 1 pour Blanc, -1 pour Bleu, 0 à égalité. Les yuko ne s'additionnent jamais en waza-ari ; un shido n'est pas un score. */
    private function lead(): int
    {
        ['white' => $white, 'blue' => $blue] = $this->state;

        return [$white['waza_ari'], $white['yuko']] <=> [$blue['waza_ari'], $blue['yuko']];
    }

    /** Le chronomètre repart de zéro, à l'arrêt : le golden score se lance avec hajime. regular garde le temps déjà combattu. */
    private function startGolden(): void
    {
        $this->state = [...$this->state, 'running' => false, 'frozen' => false, 'golden' => true, 'regular' => $this->state['elapsed'], 'elapsed' => 0];
    }

    private function finish(?string $winner, WinReason $reason): void
    {
        $this->stop();
        $this->state['end'] = ['winner' => $winner, 'reason' => $reason];
    }

    private function stop(): void
    {
        $this->release();
        [$this->state['running'], $this->state['frozen']] = [false, false];
    }

    /** Fin de l'immobilisation : le score suit la durée (article 7). */
    private function release(): void
    {
        $hold = $this->state['osaekomi'];
        $this->state['osaekomi'] = null;

        if ($hold && $value = $this->holdValue($hold['ms'])) {
            $this->state[$hold['side']][$value]++;
        }
    }

    private function holdValue(int $ms): ?string
    {
        return match (true) {
            $ms >= $this->rules['ippon_ms'] => 'ippon',
            $ms >= $this->rules['waza_ari_ms'] => 'waza_ari',
            $ms >= $this->rules['yuko_ms'] => 'yuko',
            default => null,
        };
    }

    /** Durée qui termine le combat : premier score en golden score, waza-ari s'il en manque un seul, sinon ippon. */
    private function holdLimit(): int
    {
        return match (true) {
            $this->state['golden'] => $this->rules['yuko_ms'],
            $this->state[$this->state['osaekomi']['side']]['waza_ari'] === $this->rules['waza_ari_for_ippon'] - 1 => $this->rules['waza_ari_ms'],
            default => $this->rules['ippon_ms'],
        };
    }
}
