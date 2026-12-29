<?php

namespace App\Services\Federation;

use App\Enums\AccountStatus;
use App\Enums\Audience;
use App\Enums\ScopeType;
use App\Models\Announcement;
use App\Models\Club;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Notifications\InAppNotification;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Annonces de la fédération à un groupe de comptes (ADM-11). */
class AnnouncementService
{
    public const MAX_BODY = 1000;

    public function __construct(private AccessService $access, private AuditLogger $audit) {}

    /** @param array<string, mixed> $input audiences, region_id, title, body, by_email */
    public function send(User $actor, array $input): Announcement
    {
        throw_unless($this->access->canSendAnnouncements($actor), AuthorizationException::class);
        $input['region_id'] = ($input['region_id'] ?? null) ?: null;
        $data = Validator::make($input, [
            'audiences' => ['required', 'array'],
            'audiences.*' => ['distinct', Rule::enum(Audience::class)],
            'region_id' => ['nullable', 'string', 'exists:regions,id'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:'.self::MAX_BODY],
            'by_email' => ['boolean'],
        ], ['audiences.required' => __('Choisissez au moins un groupe.')])->validate();
        $audiences = array_map(Audience::from(...), array_values($data['audiences']));

        return DB::transaction(function () use ($actor, $data, $audiences) {
            $recipients = $this->recipients($audiences, $data['region_id']);
            $count = $recipients->count();

            if ($count === 0) {
                throw ValidationException::withMessages(['audiences' => __('Aucun compte actif ne correspond à ce choix.')]);
            }

            $announcement = (new Announcement)->forceFill([
                'author_id' => $actor->id, 'region_id' => $data['region_id'], 'audiences' => $audiences,
                'title' => $data['title'], 'body' => $data['body'],
                'by_email' => $data['by_email'] ?? false, 'recipients_count' => $count,
            ]);
            $announcement->save();
            $recipients->chunkById(200, function ($users) use ($announcement) {
                Notification::send($users, new InAppNotification($announcement->title, $announcement->body, 'megaphone', announcementId: $announcement->id));

                if ($announcement->by_email) {
                    Notification::send($users, new AnnouncementNotification($announcement->title, $announcement->body));
                }
            });
            $this->audit->record('annonce.envoi', $actor, $announcement, ['destinataires' => $count]);

            return $announcement;
        });
    }

    /**
     * La région ne limite que les rôles rattachés à un club.
     *
     * @param  list<Audience>  $audiences
     * @return Builder<User>
     */
    public function recipients(array $audiences, ?string $regionId = null): Builder
    {
        return User::where('status', AccountStatus::Active)->whereHas('roleAssignments', function ($query) use ($audiences, $regionId) {
            $query->where(function ($query) use ($audiences, $regionId) {
                $query->whereRaw('1 = 0');
                foreach ($audiences as $audience) {
                    $query->orWhere(fn ($query) => $query->where('role', $audience->role())
                        ->when($regionId && $audience->role()->scopeType() === ScopeType::Club, fn ($query) => $query
                            ->whereIn('scope_id', Club::where('region_id', $regionId)->select('id'))));
                }
            });
        });
    }
}
