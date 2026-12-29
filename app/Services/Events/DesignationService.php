<?php

namespace App\Services\Events;

use App\Enums\AccountStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Models\Event;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Staff technique et arbitres retenus pour un événement (EVT-09), désignés par le président. */
class DesignationService
{
    public const ROLES = [Role::TechnicalStaff, Role::Referee];

    public function __construct(private AccessService $access, private AuditLogger $audit) {}

    /** @param array<string, mixed> $input user_id, role et position (« Responsable de la pesée ») */
    public function designate(User $actor, Event $event, array $input): RoleAssignment
    {
        $this->authorize($actor);
        $input['position'] = Str::squish((string) ($input['position'] ?? '')) ?: null;
        $data = Validator::make($input, [
            'role' => ['required', Rule::in(array_column(self::ROLES, 'value'))],
            'user_id' => ['required', 'string'],
            'position' => ['nullable', 'string', 'max:100'],
        ], ['user_id.required' => __('Choisissez une personne.')])->validate();
        $role = Role::from($data['role']);

        return DB::transaction(function () use ($actor, $event, $data, $role) {
            $event = $this->lock($event);
            $user = $this->people($role)->find($data['user_id'])
                ?? throw ValidationException::withMessages(['user_id' => __('Ce compte n\'est pas actif, ou n\'a pas le rôle « :role ».', ['role' => $role->label()])]);

            if ($event->designations()->where(['user_id' => $user->id, 'role' => $role])->exists()) {
                throw ValidationException::withMessages(['user_id' => __('Cette personne est déjà désignée.')]);
            }

            $designation = $user->roleAssignments()->create([
                'role' => $role, 'scope_type' => ScopeType::Event, 'scope_id' => $event->id, 'position' => $data['position'],
            ]);
            $this->audit->record('designation.ajout', $actor, $event, ['compte' => $user->id, 'role' => $role->value, 'fonction' => $data['position']]);

            if ($event->status === EventStatus::Published) {
                $this->summon($event, new Collection([$designation]));
            }

            return $designation;
        });
    }

    public function remove(User $actor, Event $event, string $designationId): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $event, $designationId) {
            $event = $this->lock($event);
            /** @var RoleAssignment $designation */
            $designation = $event->designations()->with('user')->findOrFail($designationId);
            $designation->delete();
            $this->audit->record('designation.retrait', $actor, $event, ['compte' => $designation->user_id, 'role' => $designation->role->value]);

            if ($event->status === EventStatus::Published) {
                $designation->user->notify(new InAppNotification(Phrase::of('Désignation retirée'), $event->title, 'calendar', route('calendar.show', $event, absolute: false)));
            }
        });
    }

    /** Convocation : à la désignation, ou à la publication pour un brouillon. @param Collection<int, RoleAssignment> $designations */
    public function summon(Event $event, Collection $designations): void
    {
        foreach ($designations->loadMissing('user') as $designation) {
            Notification::send($designation->user, new InAppNotification(
                Phrase::of('Vous êtes désigné'), Phrase::of(':event · :date · :role', ['event' => $event->title, 'date' => [$event->starts_on, $event->ends_on], 'role' => $designation->position ?? Phrase::label($designation->role)]),
                'calendar', route('designations', absolute: false),
            ));
        }
    }

    /** Comptes que le président peut encore désigner pour cet événement. @return Collection<int, User> */
    public function candidates(User $actor, Event $event, Role $role): Collection
    {
        $this->authorize($actor);

        return $this->people($role)->whereNotIn('id', $event->designations()->where('role', $role)->select('user_id'))
            ->orderBy('last_name')->orderBy('first_name')->get();
    }

    /** Événements publiés où ce compte est désigné. @return Collection<int, RoleAssignment> */
    public function of(User $user): Collection
    {
        return $user->roleAssignments()->where('scope_type', ScopeType::Event)
            ->whereIn('scope_id', Event::public()->upcoming()->where('status', EventStatus::Published)->select('id'))->with('event.region')->get()
            ->sortBy('event.starts_on')->values();
    }

    public static function hasWeighIn(RoleAssignment $designation): bool
    {
        return $designation->role === Role::TechnicalStaff && $designation->event->type === EventType::Competition;
    }

    /** @return Builder<User> */
    private function people(Role $role): Builder
    {
        return User::where('status', AccountStatus::Active)->whereRelation('roleAssignments', 'role', $role);
    }

    private function lock(Event $event): Event
    {
        $event = Event::lockForUpdate()->findOrFail($event->id);

        if ($event->status === EventStatus::Cancelled || $event->isOver()) {
            throw ValidationException::withMessages(['user_id' => __('Un événement annulé ou terminé ne se modifie plus.')]);
        }

        return $event;
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canDesignate($actor), AuthorizationException::class, __('Les désignations sont réservées au président.'));
    }
}
