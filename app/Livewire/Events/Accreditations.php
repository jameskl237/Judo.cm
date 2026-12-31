<?php

namespace App\Livewire\Events;

use App\Enums\BadgeKind;
use App\Livewire\SuggestsSearch;
use App\Models\Event;
use App\Services\Events\AccreditationService;
use App\Services\Events\Badge;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Accréditations')]
class Accreditations extends Component
{
    use SuggestsSearch;

    #[Locked]
    public string $eventId;

    #[Url(as: 'type')]
    public string $kind = '';

    #[Url(as: 'q')]
    public string $search = '';

    /** @var list<string> */
    public array $selected = [];

    public ?string $previewed = null;

    public function mount(Event $event, AccreditationService $accreditations): void
    {
        $this->authorize('manage-events');
        $this->eventId = $event->id;
        // Prêts à imprimer ; une photo manquante se coche à la main.
        $this->selected = $accreditations->badges(Auth::user(), $event)->filter(fn (Badge $badge): bool => $badge->problem === null && $badge->hasPhoto())->pluck('key')->all();
    }

    public function filter(string $kind): void
    {
        $this->kind = $kind;
    }

    public function preview(string $key): void
    {
        $this->previewed = $key;
    }

    public function remind(AccreditationService $accreditations): void
    {
        $this->resetErrorBag();
        $count = $accreditations->remind(Auth::user(), Event::findOrFail($this->eventId));
        session()->flash('status', $count > 1 ? __('Relance envoyée pour :count photos.', ['count' => $count]) : __('Relance envoyée pour une photo.'));
    }

    public function render(AccreditationService $accreditations): View
    {
        $this->authorize('manage-events');
        $event = Event::findOrFail($this->eventId);
        $badges = $accreditations->badges(Auth::user(), $event);
        $shown = $badges->when($this->kind !== '', fn ($badges) => $badges->where('kind', BadgeKind::tryFrom($this->kind)))
            ->filter(fn (Badge $badge): bool => Str::contains(Str::ascii($badge->person->full_name.' '.$badge->structure), Str::ascii(Str::squish($this->search)), true) || Str::squish($this->search) === '');
        $current = $badges->firstWhere('key', $this->previewed) ?? $shown->first();

        return view('events.accreditations', [
            'suggestions' => $this->suggestions(),
            'event' => $event,
            'badges' => $shown,
            'total' => $badges->count(),
            'ready' => $badges->filter->hasPhoto()->count(),
            'kinds' => collect(BadgeKind::cases())->mapWithKeys(fn (BadgeKind $kind) => [$kind->value => [$kind->plural(), $badges->where('kind', $kind)->count()]]),
            'current' => $current,
            'qrCode' => $current ? $accreditations->qrCode($current) : null,
        ]);
    }

    protected function suggest(string $term): iterable
    {
        return app(AccreditationService::class)->badges(Auth::user(), Event::findOrFail($this->eventId))
            ->when($this->kind !== '', fn ($badges) => $badges->where('kind', BadgeKind::tryFrom($this->kind)))
            ->filter(fn (Badge $badge): bool => self::matches($badge->person->full_name.' '.$badge->structure, $term))
            ->map(fn (Badge $badge): array => ['label' => $badge->person->full_name, 'hint' => $badge->structure]);
    }
}
