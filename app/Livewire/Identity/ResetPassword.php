<?php

namespace App\Livewire\Identity;

use App\Services\Identity\DevMailbox;
use App\Services\Identity\PasswordService;
use App\Services\Identity\SessionService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest'), Title('Nouveau mot de passe')]
class ResetPassword extends Component
{
    #[Locked]
    public string $challenge;

    public string $code = '';

    public string $password = '';

    public function submit(PasswordService $passwords, SessionService $sessions): void
    {
        $this->validate(['code' => 'required|digits:6']);
        $user = $passwords->reset($this->challenge, $this->code, $this->password);
        $this->reset('password');
        $sessions->startWeb($user, false, trustDevice: true);
        $this->redirectRoute('dashboard');
    }

    public function render(): View
    {
        return view('identity.reset-password', ['devCode' => DevMailbox::code($this->challenge)]);
    }
}
