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

    public function __construct(public string|Phrase $title, public string|Phrase $body)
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
            ->subject($this->text($this->title))
            ->greeting(__('Bonjour :full_name,', ['full_name' => $notifiable->full_name]))
            ->lines(preg_split('/\R+/', $this->text($this->body)))
            ->action(__('Ouvrir Judo.cm'), route('notifications'))
            ->salutation(__('La fédération camerounaise de judo'));
    }

    /** Un rappel suit la langue du compte ; une annonce reste telle qu'elle est écrite. */
    private function text(string|Phrase $text): string
    {
        return $text instanceof Phrase ? $text->translated() : $text;
    }
}
