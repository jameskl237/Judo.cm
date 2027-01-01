<?php

namespace App\Services\Athletes;

use App\Enums\AccountStatus;
use App\Models\Athlete;
use App\Models\Contest;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Notifications\Phrase;
use App\Services\Identity\NotificationService;
use App\Services\Media\VideoStreamService;
use Illuminate\Validation\ValidationException;

/** Judokas favoris : tout compte en suit, et reçoit une alerte à l'appel de chacun de leurs combats (ATH-09). */
class FollowService
{
    public const MAX_FOLLOWED = 50;

    public function __construct(private NotificationService $notifications, private VideoStreamService $streams) {}

    public function isFollowing(User $user, Athlete $athlete): bool
    {
        return $user->followedAthletes()->whereKey($athlete->id)->exists();
    }

    public function follow(User $user, Athlete $athlete): void
    {
        if ($this->isFollowing($user, $athlete)) {
            return;
        }
        if ($user->followedAthletes()->count() >= self::MAX_FOLLOWED) {
            throw ValidationException::withMessages(['follow' => __('Vous suivez déjà :count judokas, le maximum. Retirez-en un pour suivre celui-ci.', ['count' => self::MAX_FOLLOWED])]);
        }

        $user->followedAthletes()->syncWithoutDetaching([$athlete->id => ['created_at' => now()]]);
    }

    public function unfollow(User $user, Athlete $athlete): void
    {
        $user->followedAthletes()->detach($athlete->id);
    }

    /** Une seule alerte par combat, même pour qui suit les deux combattants. */
    public function announce(Contest $contest): void
    {
        $contest->loadMissing(['white.athlete', 'blue.athlete', 'draw.event']);
        $followers = User::where('status', AccountStatus::Active)
            ->whereHas('followedAthletes', fn ($query) => $query->whereKey([$contest->white?->athlete_id, $contest->blue?->athlete_id]));

        if (! $followers->clone()->exists()) {
            return;
        }

        $event = $contest->draw->event;
        $this->notifications->toMany($followers, new InAppNotification(
            Phrase::of('Combat appelé au tatami :tatami', ['tatami' => $contest->tatami]),
            Phrase::of(':white contre :blue · :event, combat :number', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name, 'event' => $event->title, 'number' => $contest->number]),
            'medal',
            $this->streams->live($event)->isNotEmpty() ? route('calendar.live', $event, absolute: false) : route('live', absolute: false),
        ));
    }
}
