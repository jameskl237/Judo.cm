<?php

namespace App\Livewire\Competition;

use App\Enums\EventType;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Event;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Competition\RefereeService;
use App\Services\Competition\ScheduleService;
use App\Services\Identity\AccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Organisation des combats (CMP-06 à CMP-09) : staff désigné pour cet événement, ou fédération. */
#[Title('Combats')]
class Contests extends Component
{
    #[Locked]
    public string $eventId;

    #[Url(as: 'jour')]
    public string $day = '';

    #[Url]
    public string $tatami = '1';

    /** @var array<string, mixed> */
    public array $settings = [];

    /** @var array<string, array{minutes: string, day: string}> */
    public array $rows = [];

    /** Combat dont on choisit les arbitres. */
    public ?string $refereeing = null;

    /** Combat dont on rouvre le résultat (CMP-14). */
    public ?string $reopening = null;

    public string $reason = '';

    public function mount(Event $event, ScheduleService $schedule): void
    {
        $this->eventId = $event->id;
        $this->fillSettings($event, $schedule);
    }

    public function showDay(string $day): void
    {
        $this->day = $day;
        $this->tatami = '1';
    }

    public function showTatami(string $tatami): void
    {
        $this->tatami = $tatami;
    }

    public function save(ScheduleService $schedule): void
    {
        $this->resetErrorBag();
        $empty = fn (mixed $value): mixed => $value === '' ? null : $value;
        $event = $schedule->configure(Auth::user(), $this->event(), [
            ...array_map($empty, $this->settings), 'categories' => array_map(fn (array $row): array => array_map($empty, $row), $this->rows),
        ]);
        $this->fillSettings($event, $schedule);
        session()->flash('status', __('Réglages enregistrés.'));
    }

    public function plan(ScheduleService $schedule): void
    {
        $this->resetErrorBag();
        $schedule->plan(Auth::user(), $this->event());
        session()->flash('status', __('Combats répartis. Vous pouvez encore ajuster l\'ordre.'));
    }

    /** @param string $to up, down, ou un numéro de tatami */
    public function move(string $contestId, string $to, ScheduleService $schedule): void
    {
        $this->resetErrorBag();
        $contest = $schedule->contests($this->event())->findOrFail($contestId);
        $schedule->move(Auth::user(), $contest, in_array($to, ['up', 'down'], true) ? ['move' => $to] : ['tatami' => $to]);
        session()->flash('status', __('Combat :number · :category déplacé. Les heures sont recalculées.', ['number' => $contest->number, 'category' => $contest->draw->category->label]));
    }

    public function callContest(string $contestId, ScheduleService $schedule, CallService $calls): void
    {
        $this->resetErrorBag();
        $contest = $schedule->contests($this->event())->findOrFail($contestId);
        $calls->call(Auth::user(), $contest);
        session()->flash('status', __('Combat :number · :category appelé sur le tatami :tatami.', ['number' => $contest->number, 'category' => $contest->draw->category->label, 'tatami' => $contest->tatami]));
    }

    public function cancelCall(string $contestId, ScheduleService $schedule, CallService $calls): void
    {
        $this->resetErrorBag();
        $contest = $schedule->contests($this->event())->findOrFail($contestId);
        $calls->cancel(Auth::user(), $contest);
        session()->flash('status', __('Appel du combat :number annulé.', ['number' => $contest->number]));
    }

    public function completeReferees(RefereeService $referees, bool $restart = false): void
    {
        $this->resetErrorBag();
        $empty = $referees->complete(Auth::user(), $this->event(), $restart);
        session()->flash('status', $empty === 0 ? __('Tous les combats ont leurs arbitres.')
            : __('Arbitres affectés. :empty :choice : aucun arbitre libre, hors du club des combattants.', ['empty' => $empty, 'choice' => $empty > 1 ? __('places restent vides') : __('place reste vide')]));
    }

    public function askReopen(string $contestId): void
    {
        $this->resetErrorBag();
        $this->reason = '';
        $this->reopening = $this->reopening === $contestId ? null : $contestId;
    }

    /** Un combat rouvert se corrige au pupitre de son tatami. */
    public function reopen(ScheduleService $schedule, DeskService $desk): void
    {
        $this->resetErrorBag();
        $this->reason = trim($this->reason);
        $this->validate(['reason' => ['required', 'string', 'min:3', 'max:150']], attributes: ['reason' => __('motif')]);
        $contest = $schedule->contests($this->event())->findOrFail($this->reopening);
        $desk->reopen(Auth::user(), $contest, $this->reason, (string) Str::uuid());
        $this->redirectRoute('desk', [$this->eventId, $contest->tatami]);
    }

    public function askReferees(string $contestId): void
    {
        $this->resetErrorBag();
        $this->refereeing = $this->refereeing === $contestId ? null : $contestId;
    }

    public function assign(int $position, string $userId, ScheduleService $schedule, RefereeService $referees): void
    {
        $this->resetErrorBag();
        $contest = $schedule->contests($this->event())->findOrFail($this->refereeing);
        $referees->assign(Auth::user(), $contest, ['position' => $position, 'user_id' => $userId === '' ? null : $userId]);
        session()->flash('status', __('Arbitres du combat :number · :category enregistrés.', ['number' => $contest->number, 'category' => $contest->draw->category->label]));
    }

    public function render(ScheduleService $schedule, RefereeService $referees, CallService $calls, AccessService $access): View
    {
        $event = $this->event();
        abort_unless($access->canRunCompetition(Auth::user(), $event->id), 403);
        $contests = $schedule->contests($event)->withExists('actions')->with(['white.athlete', 'white.club', 'blue.athlete', 'blue.club', 'referees.user'])->orderBy('running_order')->get();
        $planned = $contests->whereNotNull('tatami')->groupBy(fn (Contest $contest): string => $schedule->day($event, $contest->draw->category))->sortKeys();
        $day = $planned->has($this->day) ? $this->day : (string) ($planned->keys()->first(fn (string $date): bool => $date >= Event::today()) ?? $planned->keys()->last());

        return view('competition.contests', [
            'event' => $event,
            'open' => DrawService::isOpen($event),
            'total' => $contests->count(),
            'missing' => $schedule->missing($event),
            'categories' => $event->categories()->with('weightCategory.ageCategory')->whereIn('id', array_keys($this->rows))->get(),
            'planned' => $planned,
            'current' => $day,
            'tatamis' => $planned->get($day, collect())->groupBy('tatami')->sortKeys(),
            'ends' => $contests->whereNotNull('planned_at')->mapWithKeys(fn (Contest $contest): array => [$contest->id => $contest->planned_at->addMinutes($schedule->minutes($event, $contest->draw->category))]),
            'usual' => fn ($category): int => $schedule->usualMinutes($event, $category),
            'callable' => $day !== '' && $day <= Event::today(),
            'visible' => $calls->isVisible($event),
            'started' => $contests->contains('called_at', '!=', null),
            'count' => $schedule->settings($event)['tatamis'],
            'perContest' => $perContest = $schedule->settings($event)['referees'],
            'referees' => $referees->overview($event),
            'incomplete' => $contests->whereNotNull('tatami')->filter(fn (Contest $contest): bool => $contest->called_at === null && $contest->referees->count() < $perContest)->count(),
            'federal' => Auth::user()->can('manage-draws'),
        ]);
    }

    private function fillSettings(Event $event, ScheduleService $schedule): void
    {
        $this->settings = $schedule->settings($event);
        $this->rows = $event->categories()->whereIn('id', Draw::published()->where('event_id', $event->id)->select('event_category_id'))->get()
            ->mapWithKeys(fn ($category): array => [$category->id => ['minutes' => (string) $category->contest_minutes, 'day' => $schedule->day($event, $category)]])->all();
    }

    private function event(): Event
    {
        return Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
    }
}
