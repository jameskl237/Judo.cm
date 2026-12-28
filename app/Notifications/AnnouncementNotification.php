<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Copie par e-mail d'une annonce de la fédération. */
class AnnouncementNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $title, public string $body)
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
        return (new MailMessage)
            ->subject($this->title)
            ->greeting("Bonjour {$notifiable->full_name},")
            ->lines(preg_split('/\R+/', $this->body))
            ->action('Ouvrir Judo.cm', route('notifications'))
            ->salutation('La fédération camerounaise de judo');
    }
}
