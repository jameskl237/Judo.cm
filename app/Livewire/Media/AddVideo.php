<?php

namespace App\Livewire\Media;

use App\Enums\EventType;
use App\Models\Event;
use App\Services\Media\VideoUploadService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Ajout d'une vidéo filmée hors direct (VID-08) : staff désigné, ou administrateur. resources/js/upload.js envoie le fichier. */
#[Title('Ajouter une vidéo')]
class AddVideo extends Component
{
    #[Locked]
    public string $eventId;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    public function render(VideoUploadService $uploads): View
    {
        $event = Event::public()->where('type', EventType::Competition)->findOrFail($this->eventId);

        return view('media.add-video', ['event' => $event, 'contests' => $uploads->missing(Auth::user(), $event)->groupBy('draw.category.label')]);
    }
}
