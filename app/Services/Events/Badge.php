<?php

namespace App\Services\Events;

use App\Enums\BadgeKind;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Entry;
use App\Models\Event;
use App\Models\RoleAssignment;
use App\Models\User;

/** Un badge n'est pas enregistré : il se lit toujours dans l'engagement ou la désignation (EVT-11). */
readonly class Badge
{
    private function __construct(
        public string $key,
        public Event $event,
        public BadgeKind $kind,
        public Athlete|User $person,
        public ?string $detail,
        public string $structure,
        /** Ce qui rend le badge non valable, ou null. */
        public ?string $problem,
    ) {}

    public static function fromEntry(Entry $entry, Event $event): self
    {
        $accredited = in_array($entry->status, AccreditationService::ACCREDITED, true);

        return new self(
            'e-'.$entry->id, $event, BadgeKind::from($entry->function->value), $entry->athlete ?? $entry->user, $entry->category?->label,
            $entry->club->name.' · '.$entry->club->region->name,
            self::eventProblem($event) ?? ($accredited ? self::accountProblem($entry->user) : __('Engagement :status', ['status' => mb_strtolower($entry->status->label())])),
        );
    }

    public static function fromDesignation(RoleAssignment $designation, Event $event): self
    {
        return new self(
            'd-'.$designation->id, $event, $designation->role === Role::Referee ? BadgeKind::Referee : BadgeKind::Official, $designation->user,
            $designation->position ?? ($designation->role === Role::Expert ? $designation->duty()->translated() : null), __('Fédération'), self::eventProblem($event) ?? self::accountProblem($designation->user),
        );
    }

    public function hasPhoto(): bool
    {
        return $this->person->photo_path !== null;
    }

    /** « Athlète · Seniors · H −73 kg » */
    public function role(): string
    {
        return implode(' · ', array_filter([$this->kind->label(), $this->detail]));
    }

    private static function eventProblem(Event $event): ?string
    {
        return match (true) {
            $event->status === EventStatus::Cancelled => __('Événement annulé'),
            $event->status !== EventStatus::Published => __('Événement non publié'),
            $event->isOver() => __('Événement terminé'),
            default => null,
        };
    }

    private static function accountProblem(?User $user): ?string
    {
        return $user === null || $user->isActive() ? null : __('Compte désactivé');
    }
}
