<?php

namespace App\Livewire\Identity;

use App\Services\Identity\AccountService;
use App\Services\Identity\SessionService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest'), Title('Activer mon compte')]
class AcceptInvitation extends Component
{
    #[Locked]
    public string $userId;

    #[Locked]
    public string $token;

    public string $password = '';

    public bool $consent = false;

    public function mount(string $user, string $token): void
    {
        $this->userId = $user;
        $this->token = $token;
    }

    public function submit(AccountService $accounts, SessionService $sessions): void
    {
        $user = $accounts->acceptInvitation($this->userId, $this->token, $this->password, $this->consent);
        $this->reset('password');
        $sessions->startWeb($user, false, trustDevice: true);
        $this->redirectRoute('dashboard');
    }

    public function render(AccountService $accounts): View
    {
        return view('identity.accept-invitation', ['user' => $accounts->findInvitation($this->userId, $this->token)]);
    }
}
