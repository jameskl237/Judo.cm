<?php

namespace App\Services\Competition;

use App\Enums\ContestActionType;
use App\Enums\ContestState;
use App\Events\ContestUpdated;
use App\Models\Contest;
use App\Models\ContestAction;
use App\Models\Event;
use App\Models\User;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pupitre (CMP-10 à CMP-13) : le staff désigné enregistre chaque action, à l'heure du serveur.
 * L'état du combat n'est pas stocké : il se recalcule depuis le journal, sur n'importe quel appareil.
 */
class DeskService
{
    public const SIDES = ['white' => 'Blanc', 'blue' => 'Bleu'];

    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private ScheduleService $schedule,
        private ProgressService $progress,
    ) {}

    /**
     * Enregistre une action. La même clé envoyée deux fois ne compte qu'une fois : un réseau instable ne double rien.
     *
     * @param  array<string, mixed>  $input  type, side selon l'action, et sequence : dernière action vue par le pupitre
     * @return array<string, mixed> l'état du combat
     */
    public function act(User $actor, Contest $contest, array $input, ?string $key): array
    {
        $this->authorize($actor, $contest);
        $at = CarbonImmutable::now();
        $data = Validator::make([...$input, 'key' => $key], [
            'type' => ['bail', 'required', Rule::enum(ContestActionType::class)],
            'side' => [Rule::requiredIf(fn (): bool => (bool) ContestActionType::tryFrom((string) ($input['type'] ?? ''))?->hasSide()), 'nullable', Rule::in(ContestEngine::SIDES)],
            'sequence' => ['nullable', 'integer'],
            'key' => ['required', 'string', 'max:64'],
        ], ['key.required' => __('L\'en-tête Idempotency-Key est obligatoire.')], ['side' => __('combattant')])->validate();
        $type = ContestActionType::from($data['type']);
        $side = $type->hasSide() ? $data['side'] : null;

        return DB::transaction(function () use ($actor, $contest, $data, $type, $side, $at) {
            $contest = Contest::with('draw.category', 'draw.event')->lockForUpdate()->findOrFail($contest->id);
            $actions = $this->actions($contest);

            if ($known = $actions->firstWhere('idempotency_key', $data['key'])) {
                if ($known->type !== $type || $known->side !== $side) {
                    $this->refuse(__('Cette clé a déjà servi pour une autre action.'));
                }

                return $this->describe($contest, $actions, $at);
            }

            $this->assertPlayable($contest);
            $this->assertCurrent($data['sequence'] ?? null, $actions);
            $contest->rules = $actions->isEmpty() ? $this->rules($contest) : $contest->rules;
            // Deux postes ne peuvent pas faire reculer l'heure.
            $at = $actions->isEmpty() ? $at : $at->max($actions->last()->occurred_at);
            $engine = $this->replay($contest, $actions, $at);
            ['elapsed' => $elapsed, 'golden' => $golden] = $engine->state();
            $cancelled = $type === ContestActionType::Undo ? $actions->firstWhere('sequence', $engine->lastId()) : null;
            $sequence = ($actions->last()?->sequence ?? 0) + 1;

            try {
                $engine->apply($sequence, $type, $side, $at->getTimestampMs());
            } catch (DomainException $e) {
                $this->refuse(__($e->getMessage()));
            }

            $action = (new ContestAction)->forceFill([
                'contest_id' => $contest->id, 'sequence' => $sequence, 'type' => $type, 'side' => $side, 'occurred_at' => $at, 'clock_ms' => $elapsed, 'golden' => $golden,
                'operator_id' => $actor->id, 'cancels_id' => $cancelled?->id, 'idempotency_key' => $data['key'],
            ]);
            $action->save();
            $contest->state = $engine->lastId() === null ? ContestState::Pending : ContestState::InProgress;
            $contest->save();

            if ($cancelled) {
                $this->audit->record('combats.correction', $actor, $contest->draw->event, [
                    ...$this->details($contest), 'action' => Phrase::french(fn (): string => $cancelled->type->label()), 'combattant' => self::SIDES[$cancelled->side] ?? null, 'temps' => self::time($cancelled->clock_ms),
                ]);
            }

            $actions->push($action->setRelation('operator', $actor));
            $state = $this->describe($contest, $actions, $at);
            ContestUpdated::dispatch($type->isClock() ? 'contest.clock' : 'contest.score', $contest->draw->event_id, $contest, $this->public($state));

            return $state;
        });
    }

    /**
     * L'opérateur confirme le vainqueur proposé par les règles : il avance dans le tirage (CMP-19), et le combat ne change plus.
     *
     * @param  int|null  $sequence  dernière action vue par l'opérateur : il ne confirme pas un résultat qui vient de changer
     * @return array<string, mixed>
     */
    public function confirm(User $actor, Contest $contest, ?int $sequence): array
    {
        $this->authorize($actor, $contest);

        return DB::transaction(function () use ($actor, $contest, $sequence) {
            $contest = Contest::with('draw.category', 'draw.event', 'white', 'blue')->lockForUpdate()->findOrFail($contest->id);
            $actions = $this->actions($contest);

            if ($contest->state === ContestState::Finished) {
                return $this->describe($contest, $actions);
            }

            $this->assertPlayable($contest);
            $this->assertCurrent($sequence, $actions);
            $engine = $this->replay($contest, $actions);
            $final = $engine->state();
            $end = $final['end'] ?? $this->refuse(__('Le combat n\'est pas terminé.'));
            $winner = $end['winner'] ? $contest->{$end['winner']} : null;
            $contest->forceFill([
                'state' => ContestState::Finished, 'winner_entry_id' => $winner?->id, 'win_reason' => $end['reason'], 'finished_at' => now(), 'confirmed_by_id' => $actor->id,
                'result' => ['white' => $final['white'], 'blue' => $final['blue'], 'golden' => $final['golden'], 'ms' => $final['elapsed'] + ($final['golden'] ? $contest->rules['duration_ms'] : 0)],
            ])->save();
            $next = $this->progress->advance($contest->draw_id);
            $this->audit->record('combats.resultat', $actor, $contest->draw->event, [
                ...$this->details($contest), 'vainqueur' => $winner?->person_name ?? 'aucun', 'motif' => Phrase::french(fn (): string => $end['reason']->label()), 'suite' => $next ? 'combat '.implode(', ', $next) : null,
            ]);
            $state = $this->describe($contest, $actions);
            ContestUpdated::dispatch('contest.ended', $contest->draw->event_id, $contest, $this->public($state));

            return $state;
        });
    }

    /** L'état à cet instant, avec le journal et les actions possibles. @return array<string, mixed> */
    public function show(User $actor, Contest $contest): array
    {
        $this->authorize($actor, $contest);

        return $this->describe($contest, $this->actions($contest));
    }

    /** Tableau d'affichage (CMP-15) : ce que toute la salle peut voir, sans l'opérateur ni le journal. @return array<string, mixed> */
    public function watch(Contest $contest): array
    {
        return $this->public($this->describe($contest, $this->actions($contest)));
    }

    /** Nombre de tatamis, même si un réglage a changé depuis la répartition. */
    public function tatamis(Event $event): int
    {
        return max($this->schedule->settings($event)['tatamis'], (int) $this->schedule->contests($event)->max('tatami'));
    }

    /** Le combat en cours d'un tatami : le dernier appelé, aujourd'hui de préférence. */
    public function current(Event $event, int $tatami): ?Contest
    {
        return $this->schedule->contests($event)->where('tatami', $tatami)->whereNotNull('called_at')->latest('called_at')->latest('running_order')->first();
    }

    public static function time(int $ms): string
    {
        return sprintf('%d:%02d', intdiv($ms, 60_000), intdiv($ms % 60_000, 1000));
    }

    /** @param Collection<int, ContestAction> $actions @return array<string, mixed> */
    private function describe(Contest $contest, Collection $actions, ?CarbonImmutable $at = null): array
    {
        $contest->rules ??= $this->rules($contest);
        $finished = $contest->state === ContestState::Finished;
        $engine = $this->replay($contest, $actions, $at ?? CarbonImmutable::now());
        $state = $engine->state();
        $end = $state['end'];
        $possible = [];

        foreach ($finished ? [] : ContestActionType::cases() as $type) {
            foreach ($type->hasSide() ? ContestEngine::SIDES : [null] as $side) {
                if ($engine->obstacle($type, $side) === null) {
                    $possible[] = $type->value.($side ? ":{$side}" : '');
                }
            }
        }

        $cancelled = $actions->pluck('cancels_id')->filter()->flip();
        $last = $actions->firstWhere('sequence', $engine->lastId());

        return [
            'state' => $contest->state->value, 'started' => $state['started'], 'golden' => $state['golden'], 'running' => $state['running'], 'frozen' => $state['frozen'],
            'clock_ms' => $state['elapsed'], 'duration_ms' => $contest->rules['duration_ms'], 'shido_limit' => $contest->rules['shido_limit'], 'osaekomi' => $state['osaekomi'],
            // Durée qui remplit la jauge d'immobilisation : celle de l'ippon.
            'hold_ms' => $contest->rules['ippon_ms'],
            // Le pupitre relit l'état à ce moment : le serveur seul applique les règles.
            'next_ms' => $engine->nextChange(),
            'white' => $engine->score('white'), 'blue' => $engine->score('blue'),
            'end' => $end ? ['winner' => $end['winner'], 'reason' => $end['reason']->value, 'label' => $end['reason']->label()] : null,
            'sequence' => $actions->last()?->sequence ?? 0, 'possible' => $possible, 'last' => $last && ! $finished ? self::name($last) : null,
            'actions' => $actions->map(fn (ContestAction $action): array => [
                'sequence' => $action->sequence, 'type' => $action->type->value, 'side' => $action->side, 'label' => $action->type === ContestActionType::Undo
                    ? __('Annulé : :name', ['name' => self::name($actions->firstWhere('id', $action->cancels_id))]) : self::name($action),
                'time' => ($action->golden ? __('GS').' ' : '').self::time($action->clock_ms), 'occurred_at' => $action->occurred_at->toIso8601ZuluString('millisecond'), 'operator' => $action->operator->full_name, 'cancelled' => $cancelled->has($action->id),
            ])->values()->all(),
        ];
    }

    /** @param array<string, mixed> $state @return array<string, mixed> */
    private function public(array $state): array
    {
        return array_diff_key($state, array_flip(['possible', 'last', 'actions']));
    }

    /** @param Collection<int, ContestAction> $actions */
    private function replay(Contest $contest, Collection $actions, ?CarbonImmutable $at = null): ContestEngine
    {
        $engine = new ContestEngine($contest->rules ?? $this->rules($contest));
        $actions->each(fn (ContestAction $action) => $engine->apply($action->sequence, $action->type, $action->side, $action->occurred_at->getTimestampMs()));
        $engine->advance(($at ?? CarbonImmutable::now())->getTimestampMs());

        return $engine;
    }

    /** Les durées viennent des réglages, pas du code. @return array<string, int> */
    private function rules(Contest $contest): array
    {
        $rules = config('contest');

        return [
            'duration_ms' => $this->schedule->minutes($contest->draw->event, $contest->draw->category) * 60_000,
            'yuko_ms' => $rules['yuko_seconds'] * 1000, 'waza_ari_ms' => $rules['waza_ari_seconds'] * 1000, 'ippon_ms' => $rules['ippon_seconds'] * 1000,
            'waza_ari_for_ippon' => $rules['waza_ari_for_ippon'], 'shido_limit' => $rules['shido_limit'],
        ];
    }

    /** @return Collection<int, ContestAction> */
    private function actions(Contest $contest): Collection
    {
        return $contest->actions()->with('operator')->orderBy('sequence')->get();
    }

    private function assertPlayable(Contest $contest): void
    {
        if (! DrawService::isOpen($contest->draw->event)) {
            $this->refuse(__('Le pupitre ne sert que pendant la compétition.'));
        }

        if ($contest->state === ContestState::Finished) {
            $this->refuse(__('Le résultat est confirmé : ce combat ne change plus.'));
        }

        if ($contest->called_at === null || ! $contest->is($this->current($contest->draw->event, $contest->tatami))) {
            $this->refuse(__('Ce combat n\'est pas celui en cours sur ce tatami.'));
        }

        if (! $contest->white_entry_id || ! $contest->blue_entry_id) {
            $this->refuse(__('Les deux combattants ne sont pas encore connus.'));
        }
    }

    /** @param Collection<int, ContestAction> $actions */
    private function assertCurrent(?int $sequence, Collection $actions): void
    {
        if ($sequence !== null && $sequence !== ($actions->last()?->sequence ?? 0)) {
            $this->refuse(__('Le combat a changé sur un autre poste. Vérifiez l\'écran, puis recommencez.'));
        }
    }

    private static function name(ContestAction $action): string
    {
        return $action->type->label().($action->side ? ' '.mb_strtolower(__(self::SIDES[$action->side])) : '');
    }

    /** @return array<string, mixed> */
    private function details(Contest $contest): array
    {
        return ['categorie' => Phrase::french(fn (): string => $contest->draw->category->label), 'combat' => $contest->number, 'tatami' => $contest->tatami];
    }

    private function authorize(User $actor, Contest $contest): void
    {
        throw_unless($this->access->canRunCompetition($actor, $contest->draw->event_id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour le pupitre de cet événement.'));
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['action' => $message]);
    }
}
