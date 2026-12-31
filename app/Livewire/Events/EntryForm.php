<?php

namespace App\Livewire\Events;

use App\Enums\EntryStatus;
use App\Enums\EventType;
use App\Models\Club;
use App\Models\Event;
use App\Models\Licence;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Le club choisit une catégorie pour chaque athlète à engager (UC-10). */
#[Title('Engager')]
class EntryForm extends Component
{
    #[Locked]
    public string $eventId;

    public string $club_id = '';

    /** @var array<string, string|bool> athlète => catégorie, ou coché hors compétition ; vide pour ne pas l'engager */
    public array $choices = [];

    /** @var list<string> licences des coachs et arbitres */
    public array $staff = [];

    public bool $video_consent = false;

    public function mount(Event $event, AccessService $access): void
    {
        $this->eventId = $event->id;
        $clubIds = $access->eventClubIds(Auth::user());
        $this->club_id = $clubIds !== null && count($clubIds) === 1 ? $clubIds[0] : '';
    }

    public function updatedClubId(): void
    {
        $this->reset('choices', 'staff');
        $this->resetErrorBag();
    }

    public function submit(EntryService $entries): void
    {
        $this->resetErrorBag();
        $athletes = collect($this->choices)->filter()->map(fn ($category, $athlete): array => [
            'function' => 'athlete', 'athlete_id' => (string) $athlete, 'event_category_id' => is_string($category) ? $category : null,
        ]);
        $staff = Licence::whereNotNull('user_id')->findMany($this->staff)
            ->map(fn (Licence $licence): array => ['function' => $licence->function->value, 'user_id' => $licence->user_id]);
        $entered = $entries->enter(Auth::user(), $this->event(), [
            'entries' => [...$athletes->values(), ...$staff], 'video_consent' => $this->video_consent,
        ]);

        $unpaid = $entered->where('status', EntryStatus::Unpaid);
        session()->flash('status', match (true) {
            $unpaid->isNotEmpty() => __('Engagement enregistré. Payez les frais pour l\'envoyer à la fédération.'),
            $entered->count() > 1 => __(':count engagements envoyés à la fédération.', ['count' => $entered->count()]),
            default => __('Engagement envoyé à la fédération.'),
        });
        $this->redirectRoute('events.show', [$this->eventId, ...($unpaid->isNotEmpty() ? ['payer' => 'club-'.$unpaid->first()->club_id] : [])]);
    }

    public function render(EntryService $entries, AccessService $access): View
    {
        $this->authorize('manage-entries');
        $event = $this->event();
        $actor = Auth::user();
        $clubIds = $access->eventClubIds($actor);

        return view('events.entry-form', [
            'event' => $event,
            'byCategory' => $event->type === EventType::Competition,
            'clubs' => Club::where('active', true)->when($clubIds !== null, fn ($query) => $query->whereIn('id', $clubIds))->orderBy('name')->get(),
            'athletes' => $this->club_id && $event->type->acceptsAthletes() && $event->type !== EventType::DanExam ? $entries->athleteCandidates($actor, $event, $this->club_id) : null,
            'people' => $this->club_id ? $entries->staffCandidates($actor, $event, $this->club_id) : null,
        ]);
    }

    private function event(): Event
    {
        return app(EventService::class)->visibleTo(Auth::user())->findOrFail($this->eventId);
    }
}
