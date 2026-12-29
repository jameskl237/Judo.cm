<?php

namespace App\Livewire\Identity;

use App\Models\User;
use App\Services\Identity\AuthService;
use App\Services\Identity\DevMailbox;
use App\Services\Identity\SessionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest'), Title('Code de connexion')]
class LoginCode extends Component
{
    public string $code = '';

    public function mount(): void
    {
        if (! session()->has('login_challenge')) {
            $this->redirectRoute('login');
        }
    }

    public function submit(AuthService $auth, SessionService $sessions): void
    {
        $this->validate(['code' => 'required|digits:6']);
        $challenge = session('login_challenge') ?? abort(419);

        $user = $auth->verifyLoginCode($challenge['id'], $this->code);
        session()->forget('login_challenge');
        $sessions->startWeb($user, $challenge['remember'], trustDevice: true);
        $this->redirectIntended(route('dashboard'));
    }

    public function resend(AuthService $auth): void
    {
        $challenge = session('login_challenge') ?? abort(419);
        session(['login_challenge.id' => $auth->sendLoginCode(User::findOrFail($challenge['user']))]);
        session()->flash('status', __('Un nouveau code a été envoyé.'));
    }

    public function render(): View
    {
        $email = User::find(session('login_challenge.user'))?->email ?? '';

        return view('identity.login-code', ['devCode' => DevMailbox::code(session('login_challenge.id')), 'email' => Str::mask($email, '•', 1, max(0, strpos($email, '@') - 1))]);
    }
}
