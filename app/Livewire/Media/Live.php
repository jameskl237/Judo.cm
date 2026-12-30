<?php

namespace App\Livewire\Media;

use App\Enums\EventType;
use App\Models\Event;
use App\Services\Competition\CallService;
use App\Services\Competition\DeskService;
use App\Services\Media\ContestVideoService;
use App\Services\Media\VideoStreamService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Direct vidéo, ouvert à tous (VID-03) : le public choisit son tatami et lit le score sur l'image (VID-04). resources/js/player.js affiche le combat suivant. */
#[Layout('layouts.public')]
class Live extends Component
{
    #[Locked]
    public string $eventId;

    #[Url]
    public string $tatami = '';

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function show(string $tatami): void
    {
        $this->tatami = $tatami;
    }

    public function render(VideoStreamService $streams, DeskService $desk, CallService $calls, ContestVideoService $videos): View
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);
        $live = $streams->live($event);
        // Un direct coupé reste choisi : il reprend tout seul quand l'image revient.
        $this->tatami = $this->tatami !== '' && (int) $this->tatami >= 1 && (int) $this->tatami <= $desk->tatamis($event) ? (string) (int) $this->tatami : (string) $live->keys()->first();
        $shown = (int) $this->tatami;
        // Le score et le combat affichés sont ceux que l'image montre, pas ceux de la salle (VID-04).
        $delay = $live->get($shown)->delay_seconds ?? 0;
        $at = CarbonImmutable::now()->subSeconds($delay);
        $contest = $shown && $live->isNotEmpty() && $calls->isVisible($event) ? $desk->current($event, $shown, $at)?->load(['white.athlete', 'white.club', 'blue.athlete', 'blue.club']) : null;

        return view('media.live', [
            'event' => $event,
            'streams' => $live,
            'hasVideos' => $live->isEmpty() && $videos->exist($event),
            'shown' => $shown,
            'stream' => $live->get($shown),
            'contest' => $contest,
            'state' => $contest ? $desk->watch($contest, $at) : null,
            'delay' => $delay,
            'hasOrder' => $calls->isVisible($event),
        ])->title(__('Direct vidéo · :title', ['title' => $event->title]));
    }
}
