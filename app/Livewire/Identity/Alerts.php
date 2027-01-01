<?php

namespace App\Livewire\Identity;

use App\Services\Identity\NotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Alertes qui viennent d'arriver, montrées sur la page ouverte de qui suit un judoka (ATH-09). */
class Alerts extends Component
{
    /** Après trois minutes, le combat est passé : l'alerte reste dans les notifications. */
    private const MINUTES = 3;

    public function open(string $id, NotificationService $notifications): void
    {
        if ($url = $notifications->markRead(Auth::user(), $id)->data['url'] ?? null) {
            $this->redirect($url);
        }
    }

    public function close(string $id, NotificationService $notifications): void
    {
        $notifications->markRead(Auth::user(), $id);
    }

    public function render(): View
    {
        return view('identity.alerts', [
            'alerts' => Auth::user()?->unreadNotifications()->where('created_at', '>=', now()->subMinutes(self::MINUTES))->limit(3)->get() ?? collect(),
        ]);
    }
}
