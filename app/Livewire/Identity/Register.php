<?php

namespace App\Livewire\Identity;

use App\Services\Identity\AccountService;
use App\Services\Identity\AuthService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest'), Title('Créer un compte client')]
class Register extends Component
{
    public string $last_name = '';

    public string $first_name = '';

    public string $email = '';

    public string $phone = '';

    public string $password = '';

    public bool $consent = false;

    public function submit(AccountService $accounts, AuthService $auth): void
    {
        $user = $accounts->register($this->all(), request()->ip());
        $this->reset('password');

        session(['login_challenge' => ['id' => $auth->sendLoginCode($user), 'user' => $user->id, 'remember' => false]]);
        $this->redirectRoute('login.code');
    }

    public function render(): View
    {
        return view('identity.register');
    }
}
