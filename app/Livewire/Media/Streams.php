<?php

namespace App\Livewire\Media;

use App\Contracts\VideoProvider;
use App\Enums\EventType;
use App\Models\Event;
use App\Models\VideoStream;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Media\ContestVideoService;
use App\Services\Media\SimulatedVideo;
use App\Services\Media\VideoStreamService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Réglage des caméras (VID-01) : staff désigné pour cet événement, ou administrateur. */
#[Title('Direct vidéo')]
class Streams extends Component
{
    #[Locked]
    public string $eventId;

    /** Direct dont la clé est affichée. */
    public ?string $showing = null;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function open(int $tatami, VideoStreamService $streams): void
    {
        $this->resetErrorBag();
        $this->showing = $streams->open(Auth::user(), $this->event(), $tatami)->id;
        session()->flash('status', __('Direct du tatami :tatami prêt. Recopiez l\'adresse et la clé dans la caméra.', ['tatami' => $tatami]));
    }

    public function close(string $streamId, VideoStreamService $streams): void
    {
        $this->resetErrorBag();
        $stream = VideoStream::where('event_id', $this->eventId)->findOrFail($streamId);
        $streams->close(Auth::user(), $stream);
        session()->flash('status', __('Direct du tatami :tatami arrêté.', ['tatami' => $stream->tatami]));
    }

    /** @param string $seconds saisi à côté du tatami */
    public function setDelay(string $streamId, string $seconds, VideoStreamService $streams): void
    {
        $this->resetErrorBag();
        $stream = VideoStream::where('event_id', $this->eventId)->findOrFail($streamId);
        $streams->setDelay(Auth::user(), $stream, $seconds);
        session()->flash('status', __('Tatami :tatami : le score attend l\'image :seconds s.', ['tatami' => $stream->tatami, 'seconds' => $stream->delay_seconds]));
    }

    public function show(string $streamId): void
    {
        $this->showing = $this->showing === $streamId ? null : $streamId;
    }

    public function cut(ContestVideoService $videos): void
    {
        $count = $videos->cutNow(Auth::user(), $this->event());
        session()->flash('status', $count === 0 ? __('Aucune vidéo à découper.') : __('Vidéos découpées : :count', ['count' => $count]));
    }

    /** Joue le rôle de la caméra, en développement seulement. */
    public function simulate(string $streamId, bool $receiving, VideoStreamService $streams): void
    {
        abort_unless(app(VideoProvider::class) instanceof SimulatedVideo, 404);
        // La liste vérifie que ce compte gère le direct.
        $stream = $streams->of(Auth::user(), $this->event())->firstWhere('id', $streamId) ?? abort(404);
        $streams->signal($stream->provider, $stream->provider_reference, $receiving);
    }

    public function render(VideoStreamService $streams, DeskService $desk, ContestVideoService $videos): View
    {
        $event = $this->event();
        $open = $streams->of(Auth::user(), $event);

        return view('media.streams', [
            'event' => $event,
            'editable' => DrawService::isOpen($event),
            'streams' => $open,
            'videos' => $videos->progress(Auth::user(), $event),
            'tatamis' => range(1, max($desk->tatamis($event), (int) $open->keys()->max())),
            'simulated' => config('services.video.provider') === 'simulated',
        ]);
    }

    private function event(): Event
    {
        return Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
    }
}
