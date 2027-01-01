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
 * Pupitre (CMP-10 à CMP-14) : le staff désigné enregistre chaque action, à l'heure du serveur.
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
        private ContestRulesService $rules,
        private ResultsService $results,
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
            $at = $this->after($actions, $at);
            $engine = $this->replay($contest, $actions, $at);
            ['elapsed' => $elapsed, 'golden' => $golden] = $engine->state();
            $cancelled = $type === ContestActionType::Undo ? $actions->firstWhere('sequence', $engine->lastId()) : null;
            $sequence = $this->sequence($actions) + 1;

            try {
                $engine->apply($sequence, $type, $side, $at->getTimestampMs());
            } catch (DomainException $e) {
                $this->refuse(__($e->getMessage()));
            }

            $this->add($actions, $contest, $actor, $data['key'], [
                'type' => $type, 'side' => $side, 'occurred_at' => $at, 'clock_ms' => $elapsed, 'golden' => $golden, 'cancels_id' => $cancelled?->id,
            ]);
            // Un combat rouvert reste celui du pupitre, même si tout y est annulé.
            $contest->state = $engine->lastId() === null && ! $this->isReopened($actions) ? ContestState::Pending : ContestState::InProgress;
            $contest->save();

            if ($cancelled) {
                $this->audit->record('combats.correction', $actor, $contest->draw->event, [
                    ...$this->details($contest), 'action' => Phrase::french(fn (): string => $cancelled->decided()->label()), 'combattant' => self::SIDES[$cancelled->side] ?? null, 'temps' => self::time($cancelled->clock_ms),
                ]);
            }

            $state = $this->describe($contest, $actions, $at);
            ContestUpdated::dispatch($type->isClock() ? 'contest.clock' : 'contest.score', $contest->draw->event_id, $contest, $this->public($state));

            return $state;
        });
    }

    /**
     * L'opérateur confirme le vainqueur proposé par les règles : il avance dans le tirage (CMP-19). Ensuite, seul reopen() permet de corriger.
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
                'result' => ['white' => $final['white'], 'blue' => $final['blue'], 'golden' => $final['golden'], 'ms' => $final['elapsed'] + $final['regular']],
            ])->save();
            $next = $this->progress->advance($contest->draw_id);
            $this->audit->record('combats.resultat', $actor, $contest->draw->event, [
                ...$this->details($contest), 'vainqueur' => $winner?->person_name ?? 'aucun', 'motif' => Phrase::french(fn (): string => $end['reason']->label()), 'suite' => $next ? 'combat '.implode(', ', $next) : null,
            ]);
            $state = $this->describe($contest, $actions);
            ContestUpdated::dispatch('contest.ended', $contest->draw->event_id, $contest, $this->public($state));
            $this->results->announce($contest, corrected: $this->isReopened($actions));

            return $state;
        });
    }

    /**
     * Remplace une décision passée par une autre, ou la retire (CMP-14). Le combat se recalcule comme si l'arbitre l'avait
     * rendue ainsi, à son instant ; la décision d'origine reste dans l'historique.
     *
     * @param  array<string, mixed>  $input  target : numéro de la décision ; decision et side : ce qui la remplace, rien pour la retirer ; sequence
     * @return array<string, mixed>
     */
    public function correct(User $actor, Contest $contest, array $input, ?string $key): array
    {
        $this->authorize($actor, $contest);
        $data = Validator::make([...$input, 'key' => $key], [
            'target' => ['required', 'integer'],
            'decision' => ['nullable', Rule::enum(ContestActionType::class)],
            'side' => ['required_with:decision', 'nullable', Rule::in(ContestEngine::SIDES)],
            'sequence' => ['nullable', 'integer'],
            'key' => ['required', 'string', 'max:64'],
        ], ['key.required' => __('L\'en-tête Idempotency-Key est obligatoire.')], ['side' => __('combattant'), 'target' => __('décision à corriger'), 'decision' => __('nouvelle décision')])->validate();
        $decision = ContestActionType::tryFrom((string) ($data['decision'] ?? ''));

        return DB::transaction(function () use ($actor, $contest, $data, $decision) {
            $contest = Contest::with('draw.category', 'draw.event')->lockForUpdate()->findOrFail($contest->id);
            $actions = $this->actions($contest);

            if ($actions->contains('idempotency_key', $data['key'])) {
                return $this->describe($contest, $actions);
            }

            $this->assertPlayable($contest);
            $this->assertCurrent($data['sequence'] ?? null, $actions);
            $target = $this->correctable($actions)->firstWhere('sequence', (int) $data['target']) ?? $this->refuse(__('Cette décision ne peut plus être corrigée.'));
            $engine = $this->replay($contest, $actions);

            if ($engine->state()['running']) {
                $this->refuse(__('Arrêtez le temps avant de corriger une décision.'));
            }

            if ($decision && ! in_array($decision, $target->decided()->alternatives(), true)) {
                $this->refuse(__('Cette décision ne peut pas remplacer la précédente.'));
            }

            if ($decision === $target->decided() && $data['side'] === $target->side) {
                $this->refuse(__('Choisissez une autre décision ou l\'autre combattant.'));
            }

            // occurred_at : l'instant où le temps était arrêté. La correction ne fait pas courir le chronomètre après lui.
            $action = $this->add($actions, $contest, $actor, $data['key'], [
                'type' => ContestActionType::Correction, 'decision' => $decision, 'side' => $decision ? $data['side'] : null, 'cancels_id' => $target->id,
                'occurred_at' => CarbonImmutable::createFromTimestampMs($engine->stoppedAt()), 'clock_ms' => $target->clock_ms, 'golden' => $target->golden,
            ]);
            $contest->forceFill(['state' => ContestState::InProgress])->save();
            $this->audit->record('combats.decision', $actor, $contest->draw->event, [
                ...$this->details($contest), 'temps' => self::time($target->clock_ms), 'avant' => Phrase::french(fn (): string => self::name($target)), 'apres' => $decision ? Phrase::french(fn (): string => self::name($action)) : 'retirée',
            ]);
            $state = $this->describe($contest, $actions);
            ContestUpdated::dispatch('contest.score', $contest->draw->event_id, $contest, $this->public($state));

            return $state;
        });
    }

    /**
     * Rouvre un résultat validé pour le corriger (CMP-14). Les combattants qu'il a placés quittent la suite du tirage,
     * tant qu'aucun de leurs combats n'est appelé ; la nouvelle validation les y replace. Le pupitre rouvre sans motif.
     *
     * @return array<string, mixed>
     */
    public function reopen(User $actor, Contest $contest, ?string $reason, ?string $key): array
    {
        $this->authorize($actor, $contest);
        ['reason' => $reason, 'key' => $key] = Validator::make(['reason' => trim((string) $reason) ?: null, 'key' => $key], [
            'reason' => ['nullable', 'string', 'min:3', 'max:150'], 'key' => ['required', 'string', 'max:64'],
        ], ['key.required' => __('L\'en-tête Idempotency-Key est obligatoire.')], ['reason' => __('motif')])->validate();

        return DB::transaction(function () use ($actor, $contest, $reason, $key) {
            // Même verrou que l'appel des combats : personne n'appelle la suite pendant ce temps.
            $event = Event::lockForUpdate()->findOrFail($contest->draw->event_id);
            $contest = Contest::with('draw.category', 'draw.event', 'winner')->lockForUpdate()->findOrFail($contest->id);
            $actions = $this->actions($contest);

            if ($actions->contains('idempotency_key', $key)) {
                return $this->describe($contest, $actions);
            }

            if (! DrawService::isOpen($event)) {
                $this->refuse(__('Un résultat ne se corrige que pendant la compétition.'));
            }

            if ($contest->state !== ContestState::Finished) {
                $this->refuse(__('Ce combat n\'a pas de résultat validé.'));
            }

            if ($actions->isEmpty()) {
                $this->refuse(__('Ce combat est gagné sans adversaire : corrigez le combat qui le précède.'));
            }

            $running = Contest::with('draw.category')->whereIn('id', $this->schedule->contests($event)->where('tatami', $contest->tatami)->whereNotNull('called_at')->select('id'))
                ->where('state', ContestState::InProgress)->lockForUpdate()->first();

            if ($running) {
                $this->refuse(__('Le combat :number (:category) est en cours sur ce tatami : validez d\'abord son résultat.', ['number' => $running->number, 'category' => $running->draw->category->label]));
            }

            ['blocking' => $blocking, 'emptied' => $emptied] = $this->progress->retract($contest);

            if ($blocking) {
                $this->refuse($blocking->state === ContestState::Pending
                    ? __('Le combat :number, qui dépend de ce résultat, est déjà appelé : annulez d\'abord son appel.', ['number' => $blocking->number])
                    : __('Trop tard : le combat :number, qui dépend de ce résultat, a déjà commencé.', ['number' => $blocking->number]));
            }

            $engine = $this->replay($contest, $actions);
            $old = ['vainqueur' => $contest->winner?->person_name ?? 'aucun', 'motif' => Phrase::french(fn (): string => $contest->win_reason->label())];
            $this->add($actions, $contest, $actor, $key, [
                'type' => ContestActionType::Reopen, 'occurred_at' => $this->after($actions, CarbonImmutable::now()), 'note' => "{$old['vainqueur']}, {$old['motif']}.".($reason ? " Motif : {$reason}" : ''),
                'clock_ms' => $engine->state()['elapsed'], 'golden' => $engine->state()['golden'],
            ]);
            $contest->forceFill(['state' => ContestState::InProgress, 'winner_entry_id' => null, 'win_reason' => null, 'finished_at' => null, 'confirmed_by_id' => null, 'result' => null])->save();
            $this->audit->record('combats.reouverture', $actor, $event, [
                ...$this->details($contest), ...$old, 'raison' => $reason, 'suite' => $emptied ? 'combat '.implode(', ', $emptied) : null,
            ]);
            $state = $this->describe($contest, $actions);
            ContestUpdated::dispatch('contest.reopened', $event->id, $contest, $this->public($state));

            return $state;
        });
    }

    /** L'état à cet instant, avec le journal et les actions possibles. @return array<string, mixed> */
    public function show(User $actor, Contest $contest): array
    {
        $this->authorize($actor, $contest);

        return $this->describe($contest, $this->actions($contest));
    }

    /**
     * Tableau d'affichage (CMP-15) : ce que toute la salle peut voir, sans l'opérateur ni le journal.
     *
     * @param  CarbonImmutable|null  $at  l'état à cet instant passé, pour une image qui arrive en retard (VID-04)
     * @return array<string, mixed>
     */
    public function watch(Contest $contest, ?CarbonImmutable $at = null): array
    {
        $actions = $this->actions($contest);

        if ($at) {
            // Une correction porte l'instant de l'arrêt du temps, mais n'est connue qu'à sa saisie.
            $actions = $actions->takeWhile(fn (ContestAction $action): bool => $action->occurred_at <= $at && $action->created_at <= $at)->values();

            if ($contest->state === ContestState::Finished && $contest->finished_at > $at) {
                $contest = (clone $contest)->forceFill(['state' => $actions->isEmpty() ? ContestState::Pending : ContestState::InProgress]);
            }
        }

        return $this->public($this->describe($contest, $actions, $at));
    }

    /**
     * De hajime à la fin du combat, pour découper sa vidéo (VID-05). Un résultat rouvert plus tard ne l'allonge pas.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable}|null null si le combat n'a pas été disputé
     */
    public function played(Contest $contest): ?array
    {
        $actions = $this->actions($contest)->takeUntil(fn (ContestAction $action): bool => $action->type === ContestActionType::Reopen)->values();
        $cancelled = $actions->where('type', ContestActionType::Undo)->pluck('cancels_id');
        $first = $actions->first(fn (ContestAction $action): bool => $action->type === ContestActionType::Hajime && ! $cancelled->contains($action->id));

        if ($first === null) {
            return null;
        }

        // Fin du temps ou de l'immobilisation, sans action ; ou dernière décision, comme hantei.
        $last = $actions->reject(fn (ContestAction $action): bool => $action->type->isCorrection())->last()->occurred_at;

        return ['from' => $first->occurred_at, 'to' => $last->max(CarbonImmutable::createFromTimestampMs($this->replay($contest, $actions)->stoppedAt()))];
    }

    /** Nombre de tatamis, même si un réglage a changé depuis la répartition. */
    public function tatamis(Event $event): int
    {
        return max($this->schedule->settings($event)['tatamis'], (int) $this->schedule->contests($event)->max('tatami'));
    }

    /** Le combat en cours d'un tatami : celui qui se joue ou se corrige, sinon le dernier appelé. $at : à cet instant passé. */
    public function current(Event $event, int $tatami, ?CarbonImmutable $at = null): ?Contest
    {
        return $this->schedule->contests($event)->where('tatami', $tatami)->whereNotNull('called_at')->when($at, fn ($query) => $query->where('called_at', '<=', $at))
            ->orderByRaw('case when state = ? then 0 else 1 end', [ContestState::InProgress->value])->latest('called_at')->latest('running_order')->first();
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
        $due = $engine->nextSignal();
        $possible = $finished && $actions->isNotEmpty() ? ['reopen'] : [];
        $correctable = $finished ? collect() : $this->correctable($actions)->pluck('sequence')->flip();

        foreach ($finished ? [] : ContestActionType::cases() as $type) {
            foreach ($type->hasSide() ? ContestEngine::SIDES : [null] as $side) {
                if ($engine->obstacle($type, $side) === null) {
                    $possible[] = $type->value.($side ? ":{$side}" : '');
                }
            }
        }

        if ($correctable->isNotEmpty() && ! $state['running']) {
            $possible[] = 'correct';
        }

        $cancelled = $actions->pluck('cancels_id')->filter()->flip();
        $last = $actions->firstWhere('sequence', $engine->lastId());

        return [
            'state' => $contest->state->value, 'started' => $state['started'], 'golden' => $state['golden'], 'running' => $state['running'], 'frozen' => $state['frozen'], 'awaiting' => $engine->awaitsDecision(),
            'clock_ms' => $state['elapsed'], 'duration_ms' => $contest->rules['duration_ms'], 'shido_limit' => $contest->rules['shido_limit'], 'osaekomi' => $state['osaekomi'],
            // Durée qui remplit la jauge d'immobilisation : celle de l'ippon.
            'hold_ms' => $contest->rules['ippon_ms'],
            // Le pupitre relit l'état à ce moment : le serveur seul applique les règles.
            'next_ms' => $engine->nextChange(),
            // Signaux sonores (CMP-18) : le dernier donné, et celui qui sonnera si rien ne se passe.
            'signal' => $state['signal'] ? ['type' => $state['signal']['type'], 'at' => $state['signal']['at'], 'ago' => max(0, $state['at'] - $state['signal']['at'])] : null,
            'due' => $due ? [...$due, 'in' => $due['at'] - $state['at']] : null,
            'white' => $engine->score('white'), 'blue' => $engine->score('blue'),
            'end' => $end ? ['winner' => $end['winner'], 'reason' => $end['reason']->value, 'label' => $end['reason']->label()] : null,
            'reopened' => ! $finished && $this->isReopened($actions),
            'sequence' => $this->sequence($actions), 'possible' => $possible, 'last' => $last && ! $finished ? self::name($last) : null,
            'actions' => $actions->map(fn (ContestAction $action): array => [
                'sequence' => $action->sequence, 'type' => $action->type->value, 'side' => $action->side, 'label' => $this->line($action, $actions),
                'decision' => $action->decided()?->value, 'choices' => $correctable->has($action->sequence) ? array_map(fn (ContestActionType $type): array => ['value' => $type->value, 'label' => $type->label()], $action->decided()->alternatives()) : [],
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
    private function replay(Contest $contest, Collection $actions, ?CarbonImmutable $until = null): ContestEngine
    {
        $engine = new ContestEngine($contest->rules ?? $this->rules($contest));
        $corrections = $actions->where('type', ContestActionType::Correction)->keyBy('cancels_id');

        foreach ($actions as $action) {
            $at = $action->occurred_at->getTimestampMs();

            if ($action->type === ContestActionType::Reopen) {
                continue;
            }

            if ($action->type === ContestActionType::Correction) {
                $engine->halt($at);

                continue;
            }

            // La dernière correction de cette décision, jouée à l'instant de l'original.
            $played = $action;
            while ($correction = $corrections->get($played->id)) {
                $played = $correction;
            }

            if ($played->decided() === null) {
                continue;
            }

            // Une décision corrigée peut finir le combat plus tôt : ce qui suivait n'a plus lieu, son annulation non plus.
            if ($corrections->isNotEmpty() && ($action->type === ContestActionType::Undo
                ? $engine->lastId() !== $actions->firstWhere('id', $action->cancels_id)?->sequence
                : $this->isRefused($engine, $played, $at))) {
                continue;
            }

            $engine->apply($played->sequence, $played->decided(), $played->side, $at);
        }

        $engine->advance(($until ?? CarbonImmutable::now())->getTimestampMs());

        return $engine;
    }

    private function isRefused(ContestEngine $engine, ContestAction $action, int $at): bool
    {
        $engine->advance($at);

        return $engine->obstacle($action->decided(), $action->side) !== null;
    }

    /** Les décisions en vigueur qui se corrigent : scores, pénalités et immobilisations. @param Collection<int, ContestAction> $actions @return Collection<int, ContestAction> */
    private function correctable(Collection $actions): Collection
    {
        $replaced = $actions->pluck('cancels_id')->filter()->flip();

        return $actions->filter(fn (ContestAction $action): bool => ! $replaced->has($action->id) && (bool) $action->decided()?->alternatives());
    }

    /** @param Collection<int, ContestAction> $actions */
    private function isReopened(Collection $actions): bool
    {
        return $actions->contains('type', ContestActionType::Reopen);
    }

    /** @param Collection<int, ContestAction> $actions */
    private function sequence(Collection $actions): int
    {
        return $actions->last()?->sequence ?? 0;
    }

    /** Deux postes ne peuvent pas faire reculer l'heure. @param Collection<int, ContestAction> $actions */
    private function after(Collection $actions, CarbonImmutable $at): CarbonImmutable
    {
        return $actions->isEmpty() ? $at : $at->max($actions->max('occurred_at'));
    }

    /** Ajoute une ligne au journal. @param Collection<int, ContestAction> $actions @param array<string, mixed> $values */
    private function add(Collection $actions, Contest $contest, User $actor, string $key, array $values): ContestAction
    {
        $action = (new ContestAction)->forceFill([...$values, 'contest_id' => $contest->id, 'sequence' => $this->sequence($actions) + 1, 'operator_id' => $actor->id, 'idempotency_key' => $key]);
        $action->save();
        $actions->push($action->setRelation('operator', $actor));

        return $action;
    }

    /** Ce que l'historique écrit pour cette ligne. @param Collection<int, ContestAction> $actions */
    private function line(ContestAction $action, Collection $actions): string
    {
        $target = $action->cancels_id ? $actions->firstWhere('id', $action->cancels_id) : null;

        return match ($action->type) {
            ContestActionType::Undo => __('Annulé : :name', ['name' => self::name($target)]),
            ContestActionType::Correction => $action->decision ? __('Corrigé : :name → :name_2', ['name' => self::name($target), 'name_2' => self::name($action)]) : __('Retiré : :name', ['name' => self::name($target)]),
            ContestActionType::Reopen => __('Résultat rouvert : :note', ['note' => $action->note]),
            default => self::name($action),
        };
    }

    /** Les règles viennent des réglages, pas du code (CMP-16). @return array<string, int|null> */
    private function rules(Contest $contest): array
    {
        $category = $contest->draw->category;
        $rules = $this->rules->for($category->weightCategory->ageCategory);
        $golden = $rules['golden_minutes'] ?? null;

        return [
            'duration_ms' => $this->schedule->minutes($contest->draw->event, $category) * 60_000,
            'golden_ms' => $golden === null ? null : $golden * 60_000,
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
            $this->refuse(__('Le résultat est validé : rouvrez-le pour le corriger.'));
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
        if ($sequence !== null && $sequence !== $this->sequence($actions)) {
            $this->refuse(__('Le combat a changé sur un autre poste. Vérifiez l\'écran, puis recommencez.'));
        }
    }

    private static function name(ContestAction $action): string
    {
        return $action->decided()->label().($action->side ? ' '.mb_strtolower(__(self::SIDES[$action->side])) : '');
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
