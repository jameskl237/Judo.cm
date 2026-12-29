<?php

namespace App\Services\Competition;

use App\Models\Contest;
use App\Models\ContestReferee;
use App\Models\Draw;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Organisation des combats (CMP-06, CMP-07) : le staff désigné règle, répartit puis ajuste. */
class ScheduleService
{
    /** Valeurs de départ, à confirmer par la fédération. minutes : durée d'un combat ; pause : entre deux combats d'un tatami. */
    public const DEFAULTS = ['tatamis' => 2, 'referees' => 3, 'starts_at' => '09:00', 'minutes' => 4, 'rest' => 10, 'pause' => 2];

    private const TIMEZONE = 'Africa/Douala';

    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private DrawService $draws,
        private ScheduleEngine $engine,
    ) {}

    /** @return array{tatamis: int, referees: int, starts_at: string, minutes: int, rest: int, pause: int} */
    public function settings(Event $event): array
    {
        return [...self::DEFAULTS, ...($event->contest_settings ?? [])];
    }

    /**
     * Réglages de la compétition (CMP-06). Ce qui n'est pas envoyé ne change pas.
     *
     * @param  array<string, mixed>  $input  avec categories : identifiant => minutes et day, vides pour la valeur commune
     */
    public function configure(User $actor, Event $event, array $input): Event
    {
        $this->authorize($actor, $event);

        return DB::transaction(function () use ($actor, $event, $input) {
            $event = $this->lock($event);
            $current = $this->settings($event);
            $data = Validator::make([...$current, 'categories' => [], ...$input], [
                'tatamis' => ['required', 'integer', 'between:1,12'],
                'referees' => ['required', 'integer', 'between:1,3'],
                'starts_at' => ['required', 'date_format:H:i'],
                'minutes' => ['required', 'integer', 'between:1,10'],
                'rest' => ['required', 'integer', 'between:0,60'],
                'pause' => ['required', 'integer', 'between:0,15'],
                'categories' => ['array'],
                'categories.*' => ['array'],
                'categories.*.minutes' => ['nullable', 'integer', 'between:1,10'],
                'categories.*.day' => ['bail', 'nullable', 'date_format:Y-m-d', Rule::date()->betweenOrEqual($event->starts_on, $event->ends_on)],
            ], [], ['categories.*.minutes' => __('durée'), 'categories.*.day' => __('jour')])->validate();
            $categories = $event->categories()->get()->keyBy('id');

            if (array_diff_key($data['categories'], $categories->all()) !== []) {
                throw ValidationException::withMessages(['categories' => __('Une catégorie ne fait pas partie de cette compétition.')]);
            }

            $settings = ['starts_at' => $data['starts_at'], ...array_map(intval(...), array_intersect_key($data, array_flip(['tatamis', 'referees', 'minutes', 'rest', 'pause'])))];
            $changed = array_keys(array_diff_assoc($settings, $current));

            $started = $this->contests($event)->whereNotNull('called_at')->get();

            if ($started->isNotEmpty() && $settings['tatamis'] < $current['tatamis']) {
                throw ValidationException::withMessages(['tatamis' => __('La compétition a commencé : on ne retire plus de tatami.')]);
            }

            foreach ($data['categories'] as $id => $row) {
                $category = $categories[$id];
                $values = [];
                if (array_key_exists('minutes', $row)) {
                    $values['contest_minutes'] = $row['minutes'] === null ? null : (int) $row['minutes'];
                }
                if (array_key_exists('day', $row)) {
                    $values['contest_day'] = $row['day'] === $event->starts_on->toDateString() ? null : $row['day'];
                }
                $category->forceFill($values);
                if ($category->isDirty('contest_day') && $started->contains('draw.event_category_id', $id)) {
                    throw ValidationException::withMessages(["categories.{$id}.day" => __('Cette catégorie a commencé : elle ne change plus de jour.')]);
                }
                if ($category->isDirty()) {
                    $category->save();
                    $changed[] = Phrase::french(fn (): string => $category->label);
                }
            }

            if ($settings['referees'] < $current['referees']) {
                ContestReferee::whereIn('contest_id', $this->contests($event)->select('id'))->where('position', '>', $settings['referees'])->delete();
            }

            if ($changed) {
                // Le nombre d'arbitres ne change ni l'ordre ni les heures.
                $event->forceFill(['contest_settings' => $settings, ...($changed === ['referees'] ? [] : ['contests_planned_at' => null])])->save();
                $this->audit->record('combats.reglages', $actor, $event, [...$settings, 'modifie' => $changed]);
            }

            return $event;
        });
    }

    /**
     * Répartit tous les combats des tirages publiés. Refaire la répartition efface les déplacements et les arbitres,
     * sauf ceux d'une journée commencée : elle garde son ordre, et les combats nouveaux passent à la fin.
     */
    public function plan(User $actor, Event $event): Event
    {
        $this->authorize($actor, $event);

        return DB::transaction(function () use ($actor, $event) {
            $event = $this->lock($event);
            $rows = $this->rows($event);

            if ($rows === []) {
                throw ValidationException::withMessages(['schedule' => __('Aucun combat à répartir : la fédération doit d\'abord publier les tirages.')]);
            }

            $settings = $this->settings($event);
            $kept = $this->startedQueues($event);
            $keptIds = array_merge([], ...array_map(fn (array $queues): array => array_merge([], ...array_values($queues)), array_values($kept)));
            $new = array_values(array_filter($rows, fn (array $row): bool => ! in_array($row['id'], $keptIds, true)));
            ContestReferee::whereIn('contest_id', array_column($new, 'id'))->delete();
            foreach ($this->engine->plan($new, $settings['tatamis'], $settings['rest'], $settings['pause']) as $day => $queues) {
                foreach ($queues as $tatami => $queue) {
                    $kept[$day][$tatami] = [...$kept[$day][$tatami] ?? [], ...$queue];
                }
            }
            $this->store($event, $rows, $kept);
            $event->forceFill(['contests_planned_at' => now()])->save();
            $this->audit->record('combats.repartition', $actor, $event, ['combats' => count($rows), 'tatamis' => $settings['tatamis']]);

            return $event;
        });
    }

    /**
     * Ajuste l'ordre à la main. Les heures sont recalculées ; un ordre impossible est refusé.
     *
     * @param  array<string, mixed>  $input  move : up ou down ; ou tatami : numéro du nouveau tatami
     */
    public function move(User $actor, Contest $contest, array $input): void
    {
        $event = $contest->draw->event;
        $this->authorize($actor, $event);

        DB::transaction(function () use ($actor, $contest, $event, $input) {
            $event = $this->lock($event);
            $settings = $this->settings($event);
            $data = Validator::make($input, [
                'move' => ['required_without:tatami', Rule::in(['up', 'down'])],
                'tatami' => ['required_without:move', 'integer', "between:1,{$settings['tatamis']}"],
            ])->validate();
            $contests = $this->contests($event)->orderBy('running_order')->get()->keyBy('id');
            $contest = $contests->get($contest->id);

            if ($event->contests_planned_at === null || $contest?->tatami === null) {
                throw ValidationException::withMessages(['schedule' => __('La répartition est à refaire avant de déplacer un combat.')]);
            }

            if ($contest->called_at !== null) {
                throw ValidationException::withMessages(['schedule' => __('Ce combat est déjà appelé : il ne se déplace plus.')]);
            }

            $queues = [];
            foreach ($contests as $row) {
                $queues[$this->day($event, $row->draw->category)][$row->tatami][] = $row->id;
            }
            $day = $this->day($event, $contest->draw->category);
            $queue = $queues[$day][$contest->tatami];
            $place = array_search($contest->id, $queue, true);
            array_splice($queue, $place, 1);

            if (isset($data['tatami'])) {
                $tatami = (int) $data['tatami'];
                if ($tatami === $contest->tatami) {
                    return;
                }
                $queues[$day][$contest->tatami] = $queue;
                $queue = $queues[$day][$tatami] ?? [];
                $place = count(array_filter($queue, fn (string $id): bool => $contests[$id]->planned_at <= $contest->planned_at));
            } else {
                $tatami = $contest->tatami;
                $place += $data['move'] === 'up' ? -1 : 1;
                if ($place < 0 || $place > count($queue)) {
                    throw ValidationException::withMessages(['schedule' => __('Ce combat est déjà :choice de son tatami.', ['choice' => $place < 0 ? __('le premier') : __('le dernier')])]);
                }
            }

            $called = count(array_filter($queue, fn (string $id): bool => $contests[$id]->called_at !== null));
            if ($place < $called && ! isset($data['tatami'])) {
                throw ValidationException::withMessages(['schedule' => __('Le combat précédent est déjà appelé.')]);
            }
            $place = max($place, $called);
            array_splice($queue, $place, 0, [$contest->id]);
            $queues[$day][$tatami] = $queue;
            $this->store($event, $this->rows($event), $queues);
            $this->audit->record('combats.deplacement', $actor, $event, [
                'categorie' => Phrase::french(fn (): string => $contest->draw->category->label), 'combat' => $contest->number, 'tatami' => $contest->tatami, 'ordre' => $contest->running_order,
                'nouveau_tatami' => $tatami, 'nouvel_ordre' => $place + 1,
            ]);
        });
    }

    /** Les journées où un combat est déjà appelé, dans leur ordre actuel. @return array<string, array<int, list<string>>> */
    private function startedQueues(Event $event): array
    {
        $contests = $this->contests($event)->whereNotNull('tatami')->orderBy('running_order')->get()
            // Une catégorie passée à un autre jour n'y est plus.
            ->filter(fn (Contest $contest): bool => $contest->planned_at->timezone(self::TIMEZONE)->toDateString() === $this->day($event, $contest->draw->category));
        $queues = [];

        foreach ($contests->groupBy(fn (Contest $contest): string => $this->day($event, $contest->draw->category)) as $day => $group) {
            if ($group->whereNotNull('called_at')->isNotEmpty()) {
                $queues[$day] = $group->groupBy('tatami')->map(fn (Collection $queue): array => $queue->modelKeys())->all();
            }
        }

        return $queues;
    }

    /** Combats à disputer, sans les exempts. @return Builder<Contest> */
    public function contests(Event $event): Builder
    {
        return Contest::with('draw.category.weightCategory.ageCategory')->whereNotNull('number')->whereIn('draw_id', Draw::published()->where('event_id', $event->id)->select('id'));
    }

    /** Catégories pesées dont le tirage n'est pas publié : leurs combats manquent. @return Collection<int, EventCategory> */
    public function missing(Event $event): Collection
    {
        return $event->categories()->whereIn('id', $this->draws->eligible($event)->select('event_category_id'))
            ->whereNotIn('id', Draw::published()->where('event_id', $event->id)->select('event_category_id'))->get();
    }

    /** Une date déplacée hors de l'événement revient au premier jour. */
    public function day(Event $event, EventCategory $category): string
    {
        $day = $category->contest_day?->toDateString();

        return $day !== null && $day >= $event->starts_on->toDateString() && $day <= $event->ends_on->toDateString() ? $day : $event->starts_on->toDateString();
    }

    public function minutes(Event $event, EventCategory $category): int
    {
        return $category->contest_minutes ?? $this->usualMinutes($event, $category);
    }

    /** Sans durée propre à la catégorie : celle de sa catégorie d'âge (CMP-16), sinon celle de la compétition. */
    public function usualMinutes(Event $event, EventCategory $category): int
    {
        return $category->weightCategory->ageCategory->contest_rules['minutes'] ?? $this->settings($event)['minutes'];
    }

    /** @return list<array<string, mixed>> */
    private function rows(Event $event): array
    {
        return $this->contests($event)->orderBy('id')->get()->toBase()->map(fn (Contest $contest): array => [
            'id' => $contest->id, 'draw' => $contest->draw_id, 'number' => $contest->number, 'phase' => $contest->phase->value, 'round' => $contest->round, 'pool' => $contest->pool,
            'day' => $this->day($event, $contest->draw->category), 'minutes' => $this->minutes($event, $contest->draw->category),
            'athletes' => array_values(array_filter([$contest->white_entry_id, $contest->blue_entry_id])), 'from' => array_values(array_filter([$contest->white_from, $contest->blue_from])),
        ])->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array<int, list<string>>>  $queues
     */
    private function store(Event $event, array $rows, array $queues): void
    {
        $settings = $this->settings($event);
        $start = $this->engine->timeline($rows, $queues, $settings['rest'], $settings['pause'])
            ?? throw ValidationException::withMessages(['schedule' => __('Déplacement impossible : un combat passerait avant un autre dont il dépend.')]);
        $minutes = array_column($rows, 'minutes', 'id');

        foreach ($queues as $day => $tatamis) {
            $opening = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$day} {$settings['starts_at']}", self::TIMEZONE);
            $midnight = $opening->endOfDay();

            foreach ($tatamis as $tatami => $queue) {
                foreach ($queue as $i => $id) {
                    $at = $opening->addMinutes($start[$id]);
                    if ($at->addMinutes($minutes[$id]) > $midnight) {
                        throw ValidationException::withMessages(['schedule' => __('La journée du :date dépasserait minuit. Ajoutez des tatamis, commencez plus tôt ou placez des catégories un autre jour.', ['date' => $opening->format(__('d/m/Y'))])]);
                    }
                    Contest::whereKey($id)->update(['tatami' => $tatami, 'running_order' => $i + 1, 'planned_at' => $at->utc()]);
                }
            }
        }
    }

    private function lock(Event $event): Event
    {
        $event = Event::lockForUpdate()->findOrFail($event->id);

        if (! DrawService::isOpen($event)) {
            throw ValidationException::withMessages(['schedule' => __('Les combats s\'organisent pour une compétition publiée, ni annulée ni terminée.')]);
        }

        return $event;
    }

    private function authorize(User $actor, Event $event): void
    {
        throw_unless($this->access->canRunCompetition($actor, $event->id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour organiser les combats de cet événement.'));
    }
}
