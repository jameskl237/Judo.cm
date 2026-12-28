<?php

namespace App\Livewire\Identity;

use App\Services\Identity\NotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Notifications')]
class Notifications extends Component
{
    use WithPagination;

    public function open(string $id, NotificationService $notifications): void
    {
        $url = $notifications->markRead(Auth::user(), $id)->data['url'] ?? null;

        if ($url) {
            $this->redirect($url);
        }
    }

    public function markAllRead(NotificationService $notifications): void
    {
        $notifications->markAllRead(Auth::user());
    }

    public function render(): View
    {
        return view('identity.notifications', [
            'notifications' => Auth::user()->notifications()->paginate(15),
            'unread' => Auth::user()->unreadNotifications()->count(),
        ]);
    }
}
