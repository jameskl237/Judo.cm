<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Services\Identity\AccountService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

class InvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[SensitiveParameter] public string $url)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $roles = implode(', ', array_map(fn (Role $role) => $role->label(), $notifiable->roles()));

        return (new MailMessage)
            ->subject(__('Bienvenue sur Judo.cm'))
            ->greeting(__('Bonjour :full_name,', ['full_name' => $notifiable->full_name]))
            ->line(__('La fédération vous donne accès à un compte **:roles**. Choisissez votre mot de passe pour l\'utiliser.', ['roles' => $roles]))
            ->action(__('Activer mon compte'), $this->url)
            ->line(__('Lien valable :invitation_hours heures.', ['invitation_hours' => AccountService::INVITATION_HOURS]))
            ->salutation(__('L\'équipe Judo.cm'));
    }
}
