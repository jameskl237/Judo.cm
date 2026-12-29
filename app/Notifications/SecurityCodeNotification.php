<?php

namespace App\Notifications;

use App\Enums\CodePurpose;
use App\Services\Identity\CodeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

class SecurityCodeNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $challengeId,
        #[SensitiveParameter] public string $code,
        public CodePurpose $purpose,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reset = $this->purpose === CodePurpose::PasswordReset;
        $mail = (new MailMessage)
            ->subject($reset ? __('Choisir un nouveau mot de passe') : __('Votre code de connexion'))
            ->greeting(__('Bonjour :full_name,', ['full_name' => $notifiable->full_name]))
            ->line($reset ? __('Voici le code pour choisir un nouveau mot de passe :') : __('Voici votre code de connexion à Judo.cm :'))
            ->line("**{$this->code}**")
            ->line(__('Il reste valable :ttl_minutes minutes. Ne le communiquez à personne.', ['ttl_minutes' => CodeService::TTL_MINUTES]));

        if ($reset) {
            $mail->action(__('Saisir le code'), route('password.reset', $this->challengeId));
        }

        return $mail->line(__('Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail.'))
            ->salutation(__('L\'équipe Judo.cm'));
    }
}
