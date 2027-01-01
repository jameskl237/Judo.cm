<?php

namespace App\Services\Identity;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Models\Announcement;
use App\Models\Order;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Alertes dans l'application. */
class NotificationService
{
    /** Ceux qui valident les contenus techniques, sauf leur auteur. */
    public function toContentReviewers(InAppNotification $notification, User $author): void
    {
        Notification::send(User::where('status', AccountStatus::Active)->whereKeyNot($author->id)->whereHas('roleAssignments', fn ($query) => $query
            ->whereIn('role', [Role::TechnicalStaff, Role::Administrator]))->get(), $notification);
    }

    /** Ceux qui traitent les dossiers au quotidien. */
    public function toFederation(InAppNotification $notification): void
    {
        Notification::send(User::where('status', AccountStatus::Active)->whereHas('roleAssignments', fn ($query) => $query
            ->whereIn('role', [Role::FederationAgent, Role::Administrator]))->get(), $notification);
    }

    /** Ceux qui traitent les commandes de la boutique (BOU-05). */
    public function toShopManagers(InAppNotification $notification): void
    {
        Notification::send(User::where('status', AccountStatus::Active)->whereHas('roleAssignments', fn ($query) => $query
            ->whereIn('role', [Role::President, Role::Administrator]))->get(), $notification);
    }

    /** L'acheteur et, pour une commande de club, les autres responsables de ce club. */
    public function toOrderOwners(Order $order, InAppNotification $notification): void
    {
        $order->buyer->notify($notification);

        if ($order->club_id !== null) {
            Notification::send(User::where('status', AccountStatus::Active)->whereKeyNot($order->user_id)->whereHas('roleAssignments', fn ($query) => $query
                ->where(['role' => Role::ClubManager, 'scope_type' => ScopeType::Club, 'scope_id' => $order->club_id]))->get(), $notification);
        }
    }

    public function toClub(string $clubId, InAppNotification $notification): void
    {
        Notification::send(User::where('status', AccountStatus::Active)->whereHas('roleAssignments', fn ($query) => $query
            ->where(['role' => Role::ClubManager, 'scope_type' => ScopeType::Club, 'scope_id' => $clubId]))->get(), $notification);
    }

    /** La même alerte pour beaucoup de comptes, écrite par paquets. @param Builder<User> $users */
    public function toMany(Builder $users, InAppNotification $notification): void
    {
        $users->select('id')->chunkById(500, function (Collection $chunk) use ($notification): void {
            DatabaseNotification::insert($chunk->map(fn (User $user): array => [
                'id' => (string) Str::uuid(), 'type' => $notification::class, 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
                'data' => json_encode($notification->toArray($user), JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ])->all());
        });
    }

    public function markRead(User $user, string $id): DatabaseNotification
    {
        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->findOrFail($id);
        $this->read($user, [$id]);

        return $notification;
    }

    public function markAllRead(User $user): void
    {
        $this->read($user);
    }

    /** Compte chaque lecture une seule fois. @param list<string>|null $ids null : toutes */
    private function read(User $user, ?array $ids = null): void
    {
        DB::transaction(function () use ($user, $ids) {
            $unread = $user->unreadNotifications()->when($ids !== null, fn ($query) => $query->whereKey($ids))->lockForUpdate()->get();
            DatabaseNotification::whereKey($unread->modelKeys())->update(['read_at' => now()]);
            Announcement::whereKey($unread->pluck('data.announcement_id')->filter()->all())->increment('read_count');
        });
    }
}
