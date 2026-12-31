<?php

namespace App\Livewire\Media;

use App\Contracts\VideoProvider;
use App\Enums\EventType;
use App\Models\Event;
use App\Services\Competition\DrawService;
use App\Services\Media\VideoStreamService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Filmer un tatami avec le téléphone, la tablette ou l'ordinateur qui ouvre cette page (VID-01). */
#[Title('Filmer un tatami')]
class Camera extends Component
{
    #[Locked]
    public string $eventId;

    #[Locked]
    public int $tatami;

    public function mount(Event $event, int $tatami): void
    {
        $this->eventId = $event->id;
        $this->tatami = $tatami;
    }

    /**
     * Prépare le direct si besoin. La page envoie ensuite l'image au serveur vidéo.
     *
     * @return array{url: string, authorization: string}
     */
    public function start(VideoStreamService $streams): array
    {
        $this->resetErrorBag();
        $event = $this->event();
        $streams->of(Auth::user(), $event);
        $streams->refresh();

        if ($streams->of(Auth::user(), $event)->get($this->tatami)?->live_since) {
            throw ValidationException::withMessages(['stream' => __('Une autre caméra filme déjà ce tatami. Arrêtez-la d’abord.')]);
        }

        return app(VideoProvider::class)->browserCamera($streams->open(Auth::user(), $event, $this->tatami));
    }

    public function render(VideoStreamService $streams): View
    {
        $event = $this->event();
        $stream = $streams->of(Auth::user(), $event)->get($this->tatami);

        return view('media.camera', ['event' => $event, 'editable' => DrawService::isOpen($event), 'filmed' => $stream?->live_since !== null]);
    }

    private function event(): Event
    {
        return Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
    }
}
