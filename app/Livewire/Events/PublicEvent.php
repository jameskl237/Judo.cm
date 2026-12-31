<?php

namespace App\Livewire\Events;

use App\Enums\EventType;
use App\Models\Event;
use App\Services\Academy\ExamResultService;
use App\Services\Academy\ExamService;
use App\Services\Academy\ExamVideoService;
use App\Services\Competition\CallService;
use App\Services\Competition\DrawService;
use App\Services\Competition\ResultsService;
use App\Services\Events\EntryService;
use App\Services\Media\ContestVideoService;
use App\Services\Media\VideoStreamService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Fiche publique, avec les engagés validés une fois la liste publiée (EVT-08). */
#[Layout('layouts.public')]
class PublicEvent extends Component
{
    #[Locked]
    public string $eventId;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function render(EntryService $entries, DrawService $draws, CallService $calls, ResultsService $results, VideoStreamService $streams, ContestVideoService $videos, ExamService $exams, ExamResultService $examResults, ExamVideoService $examVideos): View
    {
        $event = Event::public()->with(['region', 'categories', 'minGrade'])->findOrFail($this->eventId);

        return view('events.public-event', [
            'event' => $event,
            'exams' => $event->type === EventType::DanExam ? $exams->grades($event) : collect(),
            'admitted' => $event->type === EventType::DanExam ? $examResults->admitted($event) : collect(),
            // Sans compte : la page est la même pour tous.
            'examVideos' => $event->type === EventType::DanExam ? $examVideos->visibleTo(null)->where('event_id', $event->id)->get() : collect(),
            'filmed' => $streams->live($event)->isNotEmpty(),
            'hasVideos' => $videos->exist($event),
            'hasOrder' => $calls->isVisible($event),
            'hasResults' => $results->hasStarted($event),
            'hasDraws' => $draws->public($event)->exists(),
            'entries' => $entries->published($event)->sortBy('athlete.last_name')->groupBy('event_category_id'),
        ])->title($event->title);
    }
}
