<?php

namespace App\Events;

use App\Models\Contest;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un combat est appelé sur un tatami : l'écran d'appel et les téléphones se mettent à jour tout de suite.
 * Si Reverb ne répond pas, l'appel reste enregistré et les pages le lisent à leur prochaine actualisation.
 */
class ContestCalled implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function __construct(public string $eventId, public Contest $contest) {}

    public function broadcastOn(): Channel
    {
        return new Channel("competition.{$this->eventId}");
    }

    public function broadcastAs(): string
    {
        return 'contest.called';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['contest_id' => $this->contest->id, 'tatami' => $this->contest->tatami, 'number' => $this->contest->number];
    }
}
