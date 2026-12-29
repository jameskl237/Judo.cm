<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le dernier combat d'une catégorie est validé : son podium est connu, ou vient d'être corrigé.
 * Si Reverb ne répond pas, les pages le lisent à leur prochaine actualisation.
 */
class ResultsPublished implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    /**
     * @param  array{id: string, label: string}  $category
     * @param  list<array<string, mixed>>  $podium
     */
    public function __construct(public string $eventId, public array $category, public array $podium) {}

    public function broadcastOn(): Channel
    {
        return new Channel("competition.{$this->eventId}");
    }

    public function broadcastAs(): string
    {
        return 'results.published';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['category' => $this->category, 'podium' => $this->podium];
    }
}
