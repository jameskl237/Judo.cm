<?php

namespace App\Events;

use App\Models\Contest;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le pupitre vient d'enregistrer une action : contest.clock, contest.score, contest.ended ou contest.reopened.
 * Si Reverb ne répond pas, l'action reste enregistrée et les pages la lisent à leur prochaine actualisation.
 */
class ContestUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    /** @param array<string, mixed> $state état public du combat, sans l'opérateur ni le journal */
    public function __construct(public string $name, public string $eventId, public Contest $contest, public array $state) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new Channel("competition.{$this->eventId}"), new Channel("tatami.{$this->eventId}.{$this->contest->tatami}")];
    }

    public function broadcastAs(): string
    {
        return $this->name;
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['contest_id' => $this->contest->id, 'tatami' => $this->contest->tatami, 'number' => $this->contest->number, ...$this->state];
    }
}
