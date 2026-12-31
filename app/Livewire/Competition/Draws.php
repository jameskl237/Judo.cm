<?php

namespace App\Livewire\Competition;

use App\Enums\DrawStatus;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Http\Resources\DrawResource;
use App\Models\Draw;
use App\Models\Event;
use App\Services\Competition\DrawService;
use App\Services\Competition\SeedingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Tirages d'une compétition : critères, essais, contrôle et publication (CMP-01 à CMP-04). */
#[Title('Tirages')]
class Draws extends Component
{
    #[Locked]
    public string $eventId;

    #[Url(as: 'categorie')]
    public string $category = '';

    public string $format = '';

    /** @var array<string, string> engagement => rang */
    public array $ranks = [];

    /** @var array<string, mixed> */
    public array $settings = [];

    /** Catégories cochées pour l'impression. @var list<string> */
    public array $printed = [];

    public bool $withdrawing = false;

    public string $reason = '';

    public function mount(Event $event, DrawService $draws): void
    {
        $this->authorize('manage-draws');
        abort_unless($event->type === EventType::Competition && $event->published_at !== null, 404);
        $this->eventId = $event->id;
        $this->settings = $draws->settings($event);
        $this->category = $event->categories()->whereKey($this->category)->exists() ? $this->category
            : (string) $event->categories()->whereIn('id', $draws->eligible($event)->select('event_category_id'))->value('id');
        $this->select($this->category);
    }

    /** Reprend les choix du dernier tirage de cette catégorie, même retiré. */
    public function select(string $category): void
    {
        $this->category = $category;
        $this->reset('withdrawing', 'reason');
        $this->resetErrorBag();
        $last = Draw::where(['event_id' => $this->eventId, 'event_category_id' => $category])->latest('id')->first();
        $this->format = $last?->settings['format'] ?? '';
        $this->ranks = array_map(strval(...), $last?->seeds() ?? []);

        if ($last === null) {
            $this->propose(app(SeedingService::class));
        }
    }

    /** Numérote d'après l'édition précédente ; l'agent peut encore tout changer. */
    public function propose(SeedingService $seeding): void
    {
        $category = $this->event()->categories()->find($this->category);
        $order = $category ? array_keys($seeding->places($this->event(), $category)) : [];
        $this->ranks = array_map(fn (int $index): string => (string) ($index + 1), array_flip($order));
        $this->resetErrorBag();
    }

    public function saveSettings(DrawService $draws): void
    {
        $this->resetErrorBag();
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $this->settings);
        $this->settings = $draws->settings($draws->configure(Auth::user(), $this->event(), $input));
        $this->select($this->category);
        session()->flash('status', __('Critères enregistrés. Ils s\'appliquent aux prochains tirages.'));
    }

    public function generate(DrawService $draws): void
    {
        $this->resetErrorBag();
        $ranks = array_map(intval(...), array_filter($this->ranks));
        asort($ranks);

        if (array_values($ranks) !== array_keys(array_fill(1, count($ranks), 0))) {
            $this->addError('seeds', __('Numérotez les têtes de série de 1 en 1, sans doublon ni trou.'));

            return;
        }

        $draws->generate(Auth::user(), $this->event(), $this->category, ['format' => $this->format ?: null, 'seeds' => array_keys($ranks)]);
        session()->flash('status', __('Tirage effectué. Vérifiez-le, puis publiez-le ou relancez-le.'));
    }

    public function generateMissing(DrawService $draws): void
    {
        $this->resetErrorBag();
        $count = $draws->generateMissing(Auth::user(), $this->event());
        $this->select($this->category);
        session()->flash('status', $count > 1 ? __(':count tirages effectués, à vérifier.', ['count' => $count]) : __('Un tirage effectué, à vérifier.'));
    }

    /** Le tirage affiché, pas un autre relancé entre-temps par un collègue. */
    public function publish(string $drawId, DrawService $draws): void
    {
        $this->resetErrorBag();
        $draw = Draw::where('event_id', $this->eventId)->find($drawId);

        if (! $draw) {
            $this->addError('draw', __('Ce brouillon a été relancé depuis. Vérifiez le nouveau tirage.'));

            return;
        }

        $draws->publish(Auth::user(), $draw);
        session()->flash('status', __('Tirage publié. Les clubs sont prévenus.'));
    }

    public function withdraw(string $drawId, DrawService $draws): void
    {
        $this->resetErrorBag();
        $draws->withdraw(Auth::user(), Draw::where('event_id', $this->eventId)->findOrFail($drawId), $this->reason);
        $this->printed = array_values(array_diff($this->printed, [$this->category]));
        $this->select($this->category);
        session()->flash('status', __('Tirage retiré. Vous pouvez le refaire.'));
    }

    public function render(DrawService $draws, SeedingService $seeding): View
    {
        $this->authorize('manage-draws');
        $event = $this->event();
        $counts = $draws->eligible($event)->toBase()->selectRaw('event_category_id, count(*) as total')->groupBy('event_category_id')->pluck('total', 'event_category_id');
        $statuses = Draw::current()->where('event_id', $event->id)->pluck('status', 'event_category_id');
        $category = $event->categories()->find($this->category);
        $draw = $category ? $draws->current($category)?->load([...DrawResource::RELATIONS, 'publishedBy']) : null;

        return view('competition.draws', [
            'event' => $event,
            'open' => DrawService::isOpen($event),
            'categories' => $event->categories()->get()->filter(fn ($row) => $counts->has($row->id) || $statuses->has($row->id) || $row->id === $this->category),
            'counts' => $counts,
            'statuses' => $statuses,
            'showable' => $event->status === EventStatus::Published && $statuses->contains(DrawStatus::Published),
            'missing' => $counts->keys()->diff($statuses->keys())->count(),
            'current' => $category,
            'draw' => $draw,
            'verified' => $draw?->status === DrawStatus::Published && $draws->verify($draw),
            'outdated' => $draw?->status === DrawStatus::Draft && $draws->isOutdated($draw),
            'entries' => $category ? $draws->eligible($event)->with(['athlete', 'club'])->where('event_category_id', $category->id)->get()->sortBy('athlete.last_name') : collect(),
            // Validés mais absents du tirage : pas pesés, ou un supplément reste à payer.
            'unweighed' => $category ? $category->entries()->where('status', 'validated')->doesntHave('weighIns')->count() : 0,
            'unpaid' => $category ? $event->entries()->with('weighIn')->where('status', 'awaiting_payment')->get()->where('weighIn.event_category_id', $category->id)->count() : 0,
            'withdrawn' => $category ? Draw::with('withdrawnBy')->where(['event_category_id' => $category->id, 'status' => DrawStatus::Withdrawn])->latest('id')->get() : collect(),
            'previous' => $seeding->previous($event),
            'sameName' => $seeding->sameName($event),
            'candidates' => $seeding->candidates($event),
            'places' => $category ? $seeding->places($event, $category) : [],
            'seedCount' => $draws->settings($event)['seeds'],
        ]);
    }

    private function event(): Event
    {
        return Event::public()->findOrFail($this->eventId);
    }
}
