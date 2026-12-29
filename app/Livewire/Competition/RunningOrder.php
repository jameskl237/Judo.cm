<?php

namespace App\Livewire\Competition;

use App\Enums\EventType;
use App\Enums\ScopeType;
use App\Models\Athlete;
use App\Models\Contest;
use App\Models\Event;
use App\Services\Competition\CallService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Ordre de passage sur le téléphone des coachs (CMP-09), ouvert à tous. */
#[Layout('layouts.public')]
class RunningOrder extends Component
{
    #[Locked]
    public string $eventId;

    #[Url(as: 'jour')]
    public string $day = '';

    /** null : le club du compte connecté, s'il a des combats. */
    #[Url]
    public ?string $club = null;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    #[On('echo:competition.{eventId},.contest.called')]
    public function called(): void {}

    public function showDay(string $day): void
    {
        $this->day = $day;
    }

    public function render(CallService $calls): View
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
        $board = $calls->board($event, $this->day);
        $contests = collect($board['tatamis'])->flatMap(fn (array $row) => $row['next']->toBase()->prepend($row['current'])->filter());
        $clubs = $contests->flatMap(fn (Contest $contest): array => [$contest->white?->club, $contest->blue?->club])->filter()->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->pluck('name', 'id');
        $this->club ??= (string) collect($this->myClubs())->first(fn (string $id): bool => $clubs->has($id));

        $mine = $this->club === '' ? null : $contests
            ->filter(fn (Contest $contest): bool => in_array($this->club, [$contest->white?->club_id, $contest->blue?->club_id], true))
            ->sortBy(fn (Contest $contest): int => $contest->called_at ? 0 : $board['expected'][$contest->id]->getTimestamp())->values();

        return view('competition.running-order', [
            // La propriété « day » masquerait la journée affichée.
            ...$board, 'shown' => $board['day'], 'event' => $event, 'clubs' => $clubs, 'mine' => $mine, 'today' => $board['day'] === Event::today(),
            // Combats à passer avant, sur le même tatami.
            'before' => collect($board['tatamis'])->flatMap(fn (array $row) => $row['next']->pluck('id')->flip())->all(),
        ])->title(__('Ordre de passage · :title', ['title' => $event->title]));
    }

    /** @return list<string> */
    private function myClubs(): array
    {
        $user = Auth::user();

        return $user ? [
            ...$user->roleAssignments->where('scope_type', ScopeType::Club)->pluck('scope_id')->filter(),
            ...Athlete::where('user_id', $user->id)->pluck('club_id')->filter(),
        ] : [];
    }
}
