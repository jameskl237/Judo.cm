<?php

namespace App\Listeners;

use App\Events\ContestCalled;
use App\Services\Athletes\FollowService;

/** Synchrone : l'alerte ne sert que si elle arrive avant le combat. Un échec n'empêche jamais l'appel. */
class NotifyFollowers
{
    public function __construct(private FollowService $follows) {}

    public function handle(ContestCalled $event): void
    {
        rescue(fn () => $this->follows->announce($event->contest));
    }
}
