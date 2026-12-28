<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Alerte affichée dans l'application, écrite tout de suite en base. */
class InAppNotification extends Notification
{
    /** @param string|null $url adresse interne, sans le domaine */
    public function __construct(
        public string $title,
        public string $body,
        public string $icon = 'bell',
        public ?string $url = null,
        public ?string $announcementId = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title, 'body' => $this->body, 'icon' => $this->icon,
            'url' => $this->url, 'announcement_id' => $this->announcementId,
        ];
    }
}
