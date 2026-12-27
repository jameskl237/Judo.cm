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
            ->subject($reset ? 'Choisir un nouveau mot de passe' : 'Votre code de connexion')
            ->greeting("Bonjour {$notifiable->full_name},")
            ->line($reset ? 'Voici le code pour choisir un nouveau mot de passe :' : 'Voici votre code de connexion à Judo.cm :')
            ->line("**{$this->code}**")
            ->line('Il reste valable '.CodeService::TTL_MINUTES.' minutes. Ne le communiquez à personne.');

        if ($reset) {
            $mail->action('Saisir le code', route('password.reset', $this->challengeId));
        }

        return $mail->line("Si vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail.")
            ->salutation("L'équipe Judo.cm");
    }
}
