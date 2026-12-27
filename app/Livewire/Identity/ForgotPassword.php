<?php

namespace App\Livewire\Identity;

use App\Services\Identity\PasswordService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest'), Title('Mot de passe oublié')]
class ForgotPassword extends Component
{
    public string $login = '';

    public function submit(PasswordService $passwords): void
    {
        $this->validate(['login' => 'required|max:255']);
        $this->redirectRoute('password.reset', $passwords->requestReset($this->login, request()->ip()));
    }

    public function render(): View
    {
        return view('identity.forgot-password');
    }
}
