<?php

namespace App\Livewire\Identity;

use App\Services\Identity\AccountService;
use App\Services\Identity\PasswordService;
use App\Services\Identity\SessionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Title('Mon compte')]
class MyAccount extends Component
{
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public string $last_name = '';

    public string $first_name = '';

    public string $phone = '';

    public string $position = '';

    public string $current_password = '';

    public string $password = '';

    public function mount(): void
    {
        $this->fill(array_map(strval(...), Auth::user()->only(['last_name', 'first_name', 'phone', 'position'])));
    }

    public function saveProfile(AccountService $accounts): void
    {
        $this->resetErrorBag();
        $accounts->updateProfile(Auth::user(), $this->only(['last_name', 'first_name', 'phone', 'position']));
        $this->phone = (string) Auth::user()->phone;
        session()->flash('status', __('Informations enregistrées.'));
    }

    public function savePhoto(AccountService $accounts): void
    {
        $this->resetErrorBag();
        $accounts->updatePhoto(Auth::user(), $this->photo);
        $this->reset('photo');
        session()->flash('status', __('Photo enregistrée.'));
    }

    public function changePassword(PasswordService $passwords): void
    {
        $this->resetErrorBag();
        $passwords->change(Auth::user(), $this->current_password, $this->password, session()->getId());
        $this->reset('current_password', 'password');
        session()->flash('status', __('Mot de passe changé. Les autres appareils ont été déconnectés.'));
    }

    public function toggleTwoFactor(AccountService $accounts): void
    {
        $accounts->setTwoFactor(Auth::user(), ! Auth::user()->two_factor_email);
    }

    public function disconnect(string $type, string $key, SessionService $sessions): void
    {
        $sessions->revokeDevice(Auth::user(), $type, $key);
    }

    public function render(SessionService $sessions): View
    {
        return view('identity.my-account', [
            'user' => Auth::user(),
            'devices' => $sessions->devices(Auth::user(), session()->getId()),
        ]);
    }
}
