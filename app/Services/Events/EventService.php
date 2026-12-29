<?php

namespace App\Services\Events;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Draw;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use App\Models\WeightCategory;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Événements de la fédération (EVT-01, EVT-02) : brouillon, publication, annulation. */
class EventService
{
    private const FIELDS = ['type', 'title', 'region_id', 'city', 'venue', 'starts_on', 'ends_on', 'entry_deadline', 'min_grade_id', 'entry_fee', 'description', 'competition_level_id'];

    public function __construct(
        private AccessService $access,
        private AuditLogger $audit,
        private NotificationService $notifications,
        private DesignationService $designations,
    ) {}

    /** @param array<string, mixed> $input avec categories : identifiants des catégories de poids ouvertes */
    public function create(User $actor, array $input): Event
    {
        $this->authorize($actor);
        $event = new Event;
        $event->forceFill(['status' => EventStatus::Draft]);

        return DB::transaction(fn (): Event => $this->save($actor, $event, $input));
    }

    /**
     * Seuls les champs présents dans $input sont modifiés.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $actor, Event $event, array $input): Event
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $event, $input) {
            $event = $this->lockEditable($event);
            $current = [
                ...$event->only(self::FIELDS), 'type' => $event->type->value,
                ...array_map(fn (string $field) => $event->$field?->toDateString(), array_combine($dates = ['starts_on', 'ends_on', 'entry_deadline'], $dates)),
                'categories' => $event->categories()->pluck('weight_category_id')->all(),
            ];

            return $this->save($actor, $event, [...$current, ...$input]);
        });
    }

    public function publish(User $actor, Event $event): Event
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $event) {
            $event = $this->lockEditable($event);

            if ($event->status !== EventStatus::Draft) {
                throw ValidationException::withMessages(['status' => __('Cet événement est déjà publié.')]);
            }

            $event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
            $this->audit->record('evenement.publication', $actor, $event);
            $this->designations->summon($event, $event->designations()->get());

            return $event;
        });
    }

    public function cancel(User $actor, Event $event, ?string $reason): Event
    {
        $this->authorize($actor);
        $reason = Str::squish((string) $reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        return DB::transaction(function () use ($actor, $event, $reason) {
            $event = $this->lockEditable($event);
            $event->forceFill(['status' => EventStatus::Cancelled, 'cancellation_reason' => $reason])->save();
            $this->audit->record('evenement.annulation', $actor, $event);

            foreach ($event->activeEntries()->distinct()->pluck('club_id') as $clubId) {
                $this->notifications->toClub($clubId, new InAppNotification(
                    Phrase::of('Événement annulé'), "{$event->title} · {$reason}", 'calendar', route('events.show', $event, absolute: false),
                ));
            }

            return $event;
        });
    }

    /** Les brouillons ne sont visibles que par la fédération. @return Builder<Event> */
    public function visibleTo(?User $user): Builder
    {
        return Event::query()->unless($user && $this->access->canManageEvents($user), fn ($query) => $query->public());
    }

    /** @param array<string, mixed> $input */
    private function save(User $actor, Event $event, array $input): Event
    {
        $input = array_map(fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $input);
        $data = $this->validate($event, $input);

        if ($event->published_at && $data['type'] !== $event->type->value) {
            throw ValidationException::withMessages(['type' => __('Le type d\'un événement publié ne change plus.')]);
        }

        if ($data['type'] !== EventType::Competition->value) {
            $data['competition_level_id'] = null;
        }

        $isNew = ! $event->exists;
        $event->fill(collect($data)->only(self::FIELDS)->all());
        $changed = array_keys($event->getDirty());

        if (array_intersect(['starts_on', 'ends_on'], $changed)) {
            $event->forceFill(['contests_planned_at' => null]);
        }

        $event->save();
        $categories = $data['type'] === EventType::Competition->value ? $data['categories'] : [];

        if ($this->syncCategories($event, $categories)) {
            $changed[] = 'categories';
        }

        if ($changed) {
            $this->audit->record($isNew ? 'evenement.creation' : 'evenement.modification', $actor, $event, ['champs' => $changed]);
        }

        return $event->refresh();
    }

    /** @param list<string> $wanted */
    private function syncCategories(Event $event, array $wanted): bool
    {
        $current = $event->categories()->get();
        $removed = $current->whereNotIn('weight_category_id', $wanted);
        $busy = $removed->first(fn (EventCategory $category): bool => $event->activeEntries()->where(fn ($query) => $query
            ->where('event_category_id', $category->id)->orWhere('entered_category_id', $category->id)
            ->orWhereHas('weighIns', fn ($query) => $query->where('event_category_id', $category->id)))->exists());

        if ($busy) {
            throw ValidationException::withMessages(['categories' => __('Des athlètes sont engagés en :busy : cette catégorie reste ouverte.', ['busy' => $busy->label])]);
        }

        $drawn = $removed->first(fn (EventCategory $category): bool => Draw::where('event_category_id', $category->id)->exists());

        if ($drawn) {
            throw ValidationException::withMessages(['categories' => __('Un tirage existe en :drawn : cette catégorie reste ouverte.', ['drawn' => $drawn->label])]);
        }

        // Un engagement retiré garde sa trace, sans la catégorie fermée.
        $event->entries()->whereIn('event_category_id', $removed->modelKeys())->update(['event_category_id' => null]);
        $event->entries()->whereIn('entered_category_id', $removed->modelKeys())->update(['entered_category_id' => null]);
        EventCategory::whereKey($removed->modelKeys())->delete();
        $added = array_diff($wanted, $current->pluck('weight_category_id')->all());

        foreach (WeightCategory::with('ageCategory')->findMany($added) as $weight) {
            (new EventCategory)->forceFill([
                'event_id' => $event->id, 'weight_category_id' => $weight->id, 'age_name' => $weight->ageCategory->name,
                'min_age' => $weight->ageCategory->min_age, 'max_age' => $weight->ageCategory->max_age,
                'sex' => $weight->sex, 'limit_kg' => $weight->limit_kg, 'is_over' => $weight->is_over,
                'over_kg' => $weight->is_over ? $weight->limit_kg : WeightCategory::where([
                    'age_category_id' => $weight->age_category_id, 'sex' => $weight->sex, 'is_over' => false, 'active' => true,
                ])->where('limit_kg', '<', $weight->limit_kg)->max('limit_kg'),
                'position' => $weight->ageCategory->position * 1000 + $weight->position,
            ])->save();
        }

        return $removed->isNotEmpty() || $added !== [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(Event $event, array $input): array
    {
        $kept = $event->exists ? $event->categories()->pluck('weight_category_id')->all() : [];
        $orKept = fn (string $table, ?string $id) => Rule::exists($table, 'id')
            ->where(fn ($query) => $query->where(fn ($query) => $query->where('active', true)->orWhere('id', $id)));
        // Un événement commencé garde sa date de début.
        $future = ($input['starts_on'] ?? null) === $event->starts_on?->toDateString() ? [] : ['after_or_equal:'.Event::today()];
        $competition = ($input['type'] ?? null) === EventType::Competition->value;

        return Validator::make($input, [
            'type' => ['required', Rule::enum(EventType::class)],
            'title' => ['required', 'string', 'max:150'],
            'region_id' => ['required', 'string', $orKept('regions', $event->region_id)],
            'city' => ['required', 'string', 'max:80'],
            'venue' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['bail', 'required', 'date_format:Y-m-d', ...$future],
            'ends_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'entry_deadline' => ['bail', $competition ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:starts_on'],
            'min_grade_id' => ['nullable', 'string', $orKept('grades', $event->min_grade_id)],
            // Vide : gratuit.
            'entry_fee' => ['nullable', 'integer', 'between:100,1000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            // Vide : aucun point au classement national.
            'competition_level_id' => ['nullable', 'string', $orKept('competition_levels', $event->competition_level_id)],
            'categories' => $competition ? ['required', 'array', 'max:200'] : ['array'],
            'categories.*' => ['string', 'distinct', Rule::exists('weight_categories', 'id')
                ->where(fn ($query) => $query->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $kept)))],
        ], [
            'categories.required' => __('Ouvrez au moins une catégorie.'),
            'ends_on.after_or_equal' => __('La fin ne peut pas précéder le début.'),
            'entry_deadline.before_or_equal' => __('La date limite ne peut pas suivre le début de l\'événement.'),
        ])->validate();
    }

    private function lockEditable(Event $event): Event
    {
        $event = Event::lockForUpdate()->findOrFail($event->id);

        if ($event->status === EventStatus::Cancelled || $event->isOver()) {
            throw ValidationException::withMessages(['status' => __('Un événement annulé ou terminé ne se modifie plus.')]);
        }

        return $event;
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageEvents($actor), AuthorizationException::class, __('Vous n\'avez pas le droit de gérer les événements.'));
    }
}
