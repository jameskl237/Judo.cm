<?php

namespace App\Livewire\Identity;

use App\Services\Identity\AuthService;
use App\Services\Identity\SessionService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest'), Title('Se connecter')]
class Login extends Component
{
    public string $login = '';

    public string $password = '';

    public bool $remember = false;

    public function submit(AuthService $auth, SessionService $sessions): void
    {
        $this->validate(['login' => 'required|max:255', 'password' => 'required|max:255']);

        $result = $auth->login(
            $this->login,
            $this->password,
            request()->cookie(SessionService::DEVICE_COOKIE),
            request()->ip(),
        );
        $this->reset('password');

        if ($result->challengeId) {
            session(['login_challenge' => ['id' => $result->challengeId, 'user' => $result->user->id, 'remember' => $this->remember]]);
            $this->redirectRoute('login.code');

            return;
        }

        $sessions->startWeb($result->user, $this->remember, trustDevice: false);
        $this->redirectIntended(route('dashboard'));
    }

    public function render(): View
    {
        return view('identity.login');
    }
}
