<?php

namespace App\Livewire\Events;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Services\Events\DesignationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Désignations d'un événement : lues par la fédération, modifiées par le président (EVT-09). */
#[Title('Désignations')]
class EventStaff extends Component
{
    #[Locked]
    public string $eventId;

    public string $role = 'technical_staff';

    public string $user_id = '';

    public string $position = '';

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function updatedRole(): void
    {
        $this->reset('user_id', 'position');
        $this->resetErrorBag();
    }

    public function add(DesignationService $designations): void
    {
        $this->resetErrorBag();
        $designations->designate(Auth::user(), Event::findOrFail($this->eventId), $this->only(['role', 'user_id', 'position']));
        $this->reset('user_id', 'position');
        session()->flash('status', __('Désignation enregistrée.'));
    }

    public function remove(string $id, DesignationService $designations): void
    {
        $this->resetErrorBag();
        $designations->remove(Auth::user(), Event::findOrFail($this->eventId), $id);
        session()->flash('status', __('Désignation retirée.'));
    }

    public function render(DesignationService $designations): View
    {
        $this->authorize('manage-events');
        $event = Event::with('designations.user')->findOrFail($this->eventId);
        $canDesignate = Auth::user()->can('designate');
        $role = Role::tryFrom($this->role);

        return view('events.event-staff', [
            'event' => $event,
            'roles' => DesignationService::ROLES,
            'canDesignate' => $canDesignate,
            'candidates' => $canDesignate && in_array($role, DesignationService::ROLES, true) ? $designations->candidates(Auth::user(), $event, $role) : collect(),
            // Les arbitres proposés par les clubs (EVT-04).
            'proposed' => $event->entries()->with('club')->where('function', 'referee')->whereIn('status', [EntryStatus::Pending, EntryStatus::Validated])->get()->keyBy('user_id'),
        ]);
    }
}
