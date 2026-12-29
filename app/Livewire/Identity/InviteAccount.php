<?php

namespace App\Livewire\Identity;

use App\Services\Identity\AccessService;
use App\Services\Identity\AccountService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Inviter un compte')]
class InviteAccount extends Component
{
    public string $last_name = '';

    public string $first_name = '';

    public string $email = '';

    public string $phone = '';

    public string $position = '';

    /** @var list<string> */
    public array $roles = [];

    public bool $two_factor = true;

    public function submit(AccountService $accounts): void
    {
        $user = $accounts->invite(
            Auth::user(),
            $this->only(['last_name', 'first_name', 'email', 'phone', 'position']),
            $this->roles,
            $this->two_factor,
        );
        session()->flash('status', __('Invitation envoyée à :email.', ['email' => $user->email]));
        $this->redirectRoute('accounts');
    }

    public function render(AccessService $access): View
    {
        return view('identity.invite-account', ['assignable' => $access->assignableRoles(Auth::user())]);
    }
}
