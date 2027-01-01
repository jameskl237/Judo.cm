<?php

namespace Tests\Unit\Competition;

use App\Enums\ContestActionType as Action;
use App\Enums\WinReason;
use App\Services\Competition\ContestEngine;
use DomainException;
use PHPUnit\Framework\TestCase;

/** Dynamique d'un combat (CMP-10 à CMP-13), règles FIJ 2025-2028. */
class ContestEngineTest extends TestCase
{
    private const RULES = ['duration_ms' => 240_000, 'yuko_ms' => 5_000, 'waza_ari_ms' => 10_000, 'ippon_ms' => 20_000, 'waza_ari_for_ippon' => 2, 'shido_limit' => 3];

    /** Rejoue « seconde => 'action côté' » puis avance jusqu'à $until. @param list<array{float|int, string}> $actions @param array<string, int|null> $rules */
    private function play(array $actions, float|int $until = 0, array $rules = []): ContestEngine
    {
        $engine = new ContestEngine([...self::RULES, ...$rules]);
        foreach ($actions as $i => [$second, $action]) {
            [$type, $side] = [...explode(' ', $action), null];
            $engine->apply($i, Action::from($type), $side, (int) (1_000_000 + $second * 1000));
        }
        $engine->advance((int) (1_000_000 + $until * 1000));

        return $engine;
    }

    /** @param list<array{float|int, string}> $actions */
    private function assertEnd(?string $winner, WinReason $reason, array $actions, float|int $until = 0): ContestEngine
    {
        $engine = $this->play($actions, $until);
        $this->assertSame(['winner' => $winner, 'reason' => $reason], $engine->state()['end']);
        $this->assertFalse($engine->state()['running']);

        return $engine;
    }

    public function test_without_golden_score_the_referees_decide_a_draw(): void
    {
        $rules = ['golden_ms' => 0];
        $this->assertNull($this->play([[0, 'hajime']], 100, $rules)->obstacle(Action::Matte));
        $this->assertNotNull($this->play([[0, 'hajime']], 100, $rules)->obstacle(Action::Decision, 'white'));

        $draw = $this->play([[0, 'hajime']], 300, $rules);
        $this->assertSame([true, false, false, 240_000, null], [$draw->awaitsDecision(), $draw->state()['golden'], $draw->state()['running'], $draw->state()['elapsed'], $draw->nextChange()]);
        $this->assertSame(1_240_000, $draw->stoppedAt());
        $this->assertNotNull($draw->obstacle(Action::Hajime));

        $end = $this->play([[0, 'hajime'], [300, 'decision blue']], 400, $rules);
        $this->assertSame(['winner' => 'blue', 'reason' => WinReason::Decision], $end->state()['end']);
        $this->assertFalse($end->awaitsDecision());
        // Annulée, la décision est de nouveau attendue.
        $this->assertTrue($this->play([[0, 'hajime'], [300, 'decision blue'], [310, 'undo']], 320, $rules)->awaitsDecision());
        // Un avantage, même donné au signal, l'emporte sans décision.
        $this->assertSame(WinReason::Score, $this->play([[0, 'hajime'], [50, 'yuko white']], 300, $rules)->state()['end']['reason']);
        $this->assertSame(WinReason::Score, $this->play([[0, 'hajime'], [241, 'yuko white']], 300, $rules)->state()['end']['reason']);
        $this->assertTrue($this->play([[0, 'hajime'], [50, 'yuko white'], [241, 'yuko blue']], 300, $rules)->awaitsDecision());
    }

    public function test_a_golden_score_can_have_a_limit(): void
    {
        $rules = ['golden_ms' => 60_000];
        $golden = $this->play([[0, 'hajime'], [250, 'hajime']], 280, $rules);
        $this->assertSame([true, 30_000, 30_000, false], [$golden->state()['golden'], $golden->state()['elapsed'], $golden->nextChange(), $golden->awaitsDecision()]);
        $this->assertTrue($this->play([[0, 'hajime'], [250, 'hajime']], 320, $rules)->awaitsDecision());
        // Une immobilisation commencée à temps va au bout.
        $this->assertSame(['winner' => 'white', 'reason' => WinReason::Score], $this->play([[0, 'hajime'], [250, 'hajime'], [308, 'osaekomi white']], 320, $rules)->state()['end']);
        $this->assertTrue($this->play([[0, 'hajime'], [250, 'hajime'], [308, 'osaekomi white'], [311, 'toketa']], 312, $rules)->awaitsDecision());
        // Sans limite, comme pour un combat enregistré avant cette règle.
        $this->assertFalse($this->play([[0, 'hajime'], [250, 'hajime']], 5000)->awaitsDecision());
    }

    /** @param array{string, int}|null $signal type et seconde du signal @param list<array{float|int, string}> $actions @param array<string, int|null> $rules */
    private function assertSignal(?array $signal, array $actions, float|int $until, array $rules = []): void
    {
        $last = $this->play($actions, $until, $rules)->state()['signal'];
        $this->assertSame($signal, $last ? [$last['type'], intdiv($last['at'] - 1_000_000, 1000)] : null);
    }

    public function test_the_end_of_time_and_of_a_hold_sound_once(): void
    {
        $this->assertSignal(null, [[0, 'hajime'], [30, 'ippon white']], 300);
        $this->assertSignal(null, [[0, 'hajime'], [30, 'osaekomi white'], [45, 'toketa']], 60);
        $this->assertSignal(['hold', 50], [[0, 'hajime'], [30, 'osaekomi white']], 300);
        $this->assertSignal(['time', 240], [[0, 'hajime']], 300);
        $this->assertSignal(['time', 240], [[0, 'hajime'], [50, 'yuko white'], [245, 'undo']], 300);
        $this->assertSignal(['time', 240], [[0, 'hajime'], [50, 'yuko white'], [242, 'yuko blue']], 300);
        // Immobilisation commencée à temps : son signal, ou celui du temps quand elle s'arrête avant.
        $this->assertSignal(['hold', 255], [[0, 'hajime'], [235, 'osaekomi white']], 300);
        $this->assertSignal(['time', 247], [[0, 'hajime'], [235, 'osaekomi white'], [247, 'toketa']], 300);
        $this->assertSignal(['hold', 256], [[0, 'hajime'], [235, 'osaekomi white'], [247, 'toketa'], [248, 'undo'], [248, 'yoshi']], 300);
        // Golden score : le temps ne sonne que s'il est limité, l'immobilisation au premier score.
        $this->assertSignal(['time', 240], [[0, 'hajime'], [250, 'hajime']], 900);
        $this->assertSignal(['time', 310], [[0, 'hajime'], [250, 'hajime']], 900, ['golden_ms' => 60_000]);
        $this->assertSignal(['hold', 265], [[0, 'hajime'], [250, 'hajime'], [260, 'osaekomi blue']], 900);
    }

    public function test_the_next_signal_is_announced(): void
    {
        $next = fn (array $actions, int $until): ?array => $this->play($actions, $until)->nextSignal();
        $this->assertSame(['type' => 'time', 'at' => 1_240_000], $next([[0, 'hajime']], 10));
        $this->assertSame(['type' => 'hold', 'at' => 1_050_000], $next([[0, 'hajime'], [30, 'osaekomi white']], 37));
        $this->assertNull($next([[0, 'hajime'], [30, 'matte']], 37));
        $this->assertNull($next([[0, 'hajime'], [250, 'hajime']], 260));
        $this->assertNull($next([], 5));
    }

    public function test_the_clock_counts_only_between_hajime_and_matte(): void
    {
        $engine = $this->play([[0, 'hajime'], [30, 'matte'], [50, 'hajime'], [60, 'sono_mama'], [90, 'yoshi']], 100);
        $this->assertSame(50_000, $engine->state()['elapsed']);
        $this->assertSame(190_000, $engine->nextChange());
        $this->assertNull($this->play([[0, 'hajime'], [30, 'matte']], 500)->nextChange());
    }

    public function test_a_hold_scores_by_its_duration(): void
    {
        foreach ([[4.9, 0, 0], [5, 1, 0], [9.9, 1, 0], [10, 0, 1], [19.9, 0, 1]] as [$seconds, $yuko, $wazaAri]) {
            foreach (['toketa', 'matte'] as $stop) {
                $engine = $this->play([[0, 'hajime'], [10, 'osaekomi blue'], [10 + $seconds, $stop]], 60);
                $this->assertSame([$yuko, $wazaAri], [$engine->state()['blue']['yuko'], $engine->state()['blue']['waza_ari']], "$seconds s, $stop");
                $this->assertNull($engine->state()['end']);
            }
        }
        $live = $this->play([[0, 'hajime'], [10, 'osaekomi blue']], 17);
        $this->assertSame([1, 0, 3000], [$live->score('blue')['yuko'], $live->state()['blue']['yuko'], $live->nextChange()]);

        $end = $this->assertEnd('blue', WinReason::Ippon, [[0, 'hajime'], [10, 'osaekomi blue']], 45);
        $this->assertSame(30_000, $end->state()['elapsed']);
        // Avec déjà un waza-ari, dix secondes suffisent.
        $end = $this->assertEnd('blue', WinReason::TwoWazaAri, [[0, 'hajime'], [5, 'waza_ari blue'], [10, 'osaekomi blue']], 45);
        $this->assertSame(20_000, $end->state()['elapsed']);
    }

    public function test_sono_mama_also_stops_the_hold(): void
    {
        $engine = $this->play([[0, 'hajime'], [10, 'osaekomi white'], [14, 'sono_mama'], [60, 'yoshi'], [63, 'toketa']], 70);
        $this->assertSame([1, 0, 24_000], [$engine->state()['white']['yuko'], $engine->state()['white']['waza_ari'], $engine->state()['elapsed']]);
    }

    public function test_a_hold_goes_on_after_the_end_of_time(): void
    {
        $start = [[0, 'hajime'], [10, 'yuko white'], [235, 'osaekomi blue']];
        $engine = $this->play($start, 246);
        $this->assertSame([240_000, null, true], [$engine->state()['elapsed'], $engine->state()['end'], $engine->state()['running']]);
        $this->assertEnd('blue', WinReason::Ippon, $start, 300);
        $this->assertEnd('blue', WinReason::Score, [...$start, [246, 'toketa']], 246);
        $this->assertEnd('white', WinReason::Score, [...$start, [238, 'toketa']], 300);
        // Yuko partout : golden score.
        $this->assertTrue($this->play([...$start, [241, 'toketa']], 241)->state()['golden']);
    }

    public function test_the_contest_ends_by_the_rules(): void
    {
        $this->assertEnd('white', WinReason::Ippon, [[0, 'hajime'], [12, 'ippon white']]);
        $this->assertEnd('blue', WinReason::TwoWazaAri, [[0, 'hajime'], [12, 'waza_ari blue'], [15, 'waza_ari blue']]);
        $this->assertEnd('white', WinReason::Penalties, [[0, 'hajime'], [1, 'shido blue'], [2, 'shido blue'], [3, 'shido blue']]);
        $this->assertEnd('white', WinReason::Penalties, [[0, 'hajime'], [1, 'hansoku_make blue']]);
        $this->assertEnd('blue', WinReason::Forfeit, [[0, 'forfeit white']]);
        // Un waza-ari vaut plus que tous les yuko, et les shido ne comptent pas au score.
        $yukos = [[0, 'hajime'], [1, 'yuko white'], [2, 'yuko white'], [3, 'yuko white'], [4, 'shido blue'], [5, 'shido blue']];
        $this->assertEnd('white', WinReason::Score, $yukos, 241);
        $this->assertEnd('blue', WinReason::Score, [...$yukos, [6, 'waza_ari blue']], 241);
    }

    public function test_golden_score_is_decided_by_the_first_score_or_the_third_shido(): void
    {
        $tied = [[0, 'hajime'], [1, 'yuko white'], [2, 'yuko blue'], [3, 'shido white'], [4, 'shido white'], [5, 'shido blue']];
        $engine = $this->play($tied, 300);
        $this->assertSame([true, false, 0, null], [$engine->state()['golden'], $engine->state()['running'], $engine->state()['elapsed'], $engine->state()['end']]);
        $golden = [...$tied, [310, 'hajime']];
        $this->assertSame([600_000, null], [$this->play($golden, 910)->state()['elapsed'], $this->play($golden, 910)->nextChange()]);
        $this->assertEnd('blue', WinReason::Score, [...$golden, [400, 'yuko blue']]);
        // Un shido seul ne décide pas : il en faut trois.
        $this->assertNull($this->play([...$golden, [400, 'shido blue']])->state()['end']);
        $this->assertEnd('blue', WinReason::Penalties, [...$golden, [400, 'shido white']]);
        $end = $this->assertEnd('white', WinReason::Score, [...$golden, [400, 'osaekomi white']], 430);
        $this->assertSame([95_000, 2], [$end->state()['elapsed'], $end->state()['white']['yuko']]);
    }

    public function test_the_operator_can_go_straight_to_golden_score(): void
    {
        $jump = [[0, 'hajime'], [60, 'golden_score']];
        $state = $this->play($jump, 100)->state();
        $this->assertSame([true, false, 0, 60_000, null], [$state['golden'], $state['running'], $state['elapsed'], $state['regular'], $state['end']]);
        $this->assertSame(30_000, $this->play([...$jump, [70, 'hajime']], 100)->state()['elapsed']);
        $this->assertEnd('blue', WinReason::Score, [...$jump, [70, 'hajime'], [80, 'yuko blue']]);
        // Annulé, le combat reprend là où il était.
        $state = $this->play([[0, 'hajime'], [50, 'matte'], [60, 'golden_score'], [70, 'undo']], 80)->state();
        $this->assertSame([false, false, 50_000, 0], [$state['golden'], $state['running'], $state['elapsed'], $state['regular']]);
        $this->assertSame(240_000, $this->play([[0, 'hajime']], 300)->state()['regular']);
        // Pas sans égalité, ni pendant une immobilisation, ni deux fois, ni si la catégorie n'en a pas.
        foreach ([[[[0, 'hajime'], [10, 'yuko white']], []], [[[0, 'hajime'], [10, 'osaekomi white']], []], [$jump, []], [[[0, 'hajime'], [10, 'ippon white']], []], [[[0, 'hajime']], ['golden_ms' => 0]]] as [$actions, $rules]) {
            $this->assertNotNull($this->play($actions, 70, $rules)->obstacle(Action::GoldenScore));
        }
    }

    public function test_a_score_given_on_the_signal_still_counts(): void
    {
        $lead = [[0, 'hajime'], [10, 'yuko white']];
        $this->assertEnd('blue', WinReason::Score, [...$lead, [242, 'waza_ari blue']], 242);
        $this->assertTrue($this->play([...$lead, [242, 'yuko blue']], 242)->state()['golden']);
        $this->assertEnd('blue', WinReason::Score, [[0, 'hajime'], [242, 'yuko blue']], 242);
        // Annulé, ce score rend la victoire à Blanc.
        $this->assertEnd('white', WinReason::Score, [...$lead, [242, 'yuko blue'], [244, 'undo']], 250);
    }

    public function test_both_fighters_can_lose(): void
    {
        $shidos = [[0, 'hajime'], [1, 'shido white'], [2, 'shido white'], [3, 'shido blue'], [4, 'shido blue'], [5, 'shido blue']];
        $this->assertEnd('white', WinReason::Penalties, $shidos);
        $this->assertEnd(null, WinReason::Penalties, [...$shidos, [6, 'shido white']]);
        $this->assertEnd(null, WinReason::Forfeit, [[0, 'forfeit white'], [1, 'forfeit blue']]);
        $this->expectException(DomainException::class);
        $this->play([[0, 'hajime'], [1, 'hansoku_make blue'], [2, 'shido white']]);
    }

    public function test_undo_gives_back_the_previous_state(): void
    {
        // Un score annulé ne touche pas au temps, qui tourne toujours.
        $engine = $this->play([[0, 'hajime'], [10, 'waza_ari white'], [20, 'undo']], 30);
        $this->assertSame([0, 30_000, true], [$engine->state()['white']['waza_ari'], $engine->state()['elapsed'], $engine->state()['running']]);
        $this->assertSame(0, $engine->lastId());
        // Une fin annulée laisse le temps arrêté, au moment de la fin.
        $engine = $this->play([[0, 'hajime'], [10, 'ippon white'], [60, 'undo']], 90);
        $this->assertSame([null, 10_000, false], [$engine->state()['end'], $engine->state()['elapsed'], $engine->state()['running']]);
        // Un matte annulé ne compte pas l'arrêt.
        $engine = $this->play([[0, 'hajime'], [10, 'matte'], [40, 'undo']], 45);
        $this->assertSame([15_000, true], [$engine->state()['elapsed'], $engine->state()['running']]);
        // Un toketa annulé rend l'immobilisation là où elle était, et retire son score.
        $engine = $this->play([[0, 'hajime'], [10, 'osaekomi blue'], [16, 'toketa'], [18, 'undo']], 19);
        $this->assertSame([7000, 0, 19_000], [$engine->state()['osaekomi']['ms'], $engine->state()['blue']['yuko'], $engine->state()['elapsed']]);
        // Un ippon donné par erreur pendant une immobilisation la laisse en attente de yoshi.
        $engine = $this->play([[0, 'hajime'], [10, 'osaekomi blue'], [16, 'ippon blue'], [18, 'undo'], [30, 'yoshi']], 32);
        $this->assertSame([8000, 18_000], [$engine->state()['osaekomi']['ms'], $engine->state()['elapsed']]);
        // Un shido retiré après la fin du temps laisse le golden score ; un score retiré le termine.
        $this->assertTrue($this->play([[0, 'hajime'], [10, 'shido white'], [250, 'undo']], 251)->state()['golden']);
        $this->assertEnd('white', WinReason::Score, [[0, 'hajime'], [5, 'yuko white'], [10, 'yuko blue'], [250, 'undo']], 251);
        // Tout annuler ramène au départ.
        $engine = $this->play([[0, 'hajime'], [10, 'shido white'], [11, 'undo'], [12, 'undo']], 50);
        $this->assertSame([false, 0, null], [$engine->state()['started'], $engine->state()['elapsed'], $engine->lastId()]);
    }

    public function test_actions_that_make_no_sense_are_refused(): void
    {
        foreach ([
            [[0, 'yuko white']], [[0, 'matte']], [[0, 'undo']], [[0, 'hajime'], [1, 'hajime']], [[0, 'hajime'], [1, 'yoshi']], [[0, 'hajime'], [1, 'toketa']],
            [[0, 'hajime'], [1, 'matte'], [2, 'osaekomi white']], [[0, 'hajime'], [1, 'osaekomi white'], [2, 'osaekomi blue']],
            [[0, 'hajime'], [1, 'sono_mama'], [2, 'hajime']], [[0, 'hajime'], [1, 'ippon white'], [2, 'yuko blue']], [[0, 'hajime'], [1, 'ippon white'], [2, 'hajime']],
        ] as $actions) {
            try {
                $this->play($actions);
            } catch (DomainException) {
                $this->addToAssertionCount(1);

                continue;
            }
            $this->fail('Refus attendu : '.json_encode($actions));
        }
    }
}
