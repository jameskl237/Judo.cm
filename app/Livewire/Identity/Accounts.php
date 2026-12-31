<?php

namespace App\Livewire\Identity;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Livewire\SuggestsSearch;
use App\Models\User;
use App\Services\Identity\AccessService;
use App\Services\Identity\AccountService;
use App\Services\Identity\DevMailbox;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Comptes et rôles')]
class Accounts extends Component
{
    use SuggestsSearch;
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $role = '';

    #[Url(as: 'statut')]
    public string $status = '';

    public ?string $selectedId = null;

    /** @var list<string> */
    public array $roles = [];

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function select(string $id): void
    {
        $user = User::findOrFail($id);
        $this->resetErrorBag();
        $this->selectedId = $user->id;
        $this->roles = array_column($user->roles(), 'value');
    }

    public function saveRoles(AccountService $accounts): void
    {
        $this->resetErrorBag();
        $accounts->updateRoles(Auth::user(), $this->selected(), $this->roles);
        session()->flash('status', __('Rôles enregistrés.'));
    }

    public function disable(AccountService $accounts): void
    {
        $accounts->disable(Auth::user(), $this->selected());
        session()->flash('status', __('Compte désactivé.'));
    }

    public function enable(AccountService $accounts): void
    {
        $accounts->enable(Auth::user(), $this->selected());
        session()->flash('status', __('Compte réactivé.'));
    }

    public function resetAccess(AccountService $accounts): void
    {
        $accounts->resetAccess(Auth::user(), $this->selected());
        session()->flash('status', __('Un lien d\'activation a été envoyé.'));
    }

    public function render(AccessService $access): View
    {
        $this->authorize('manage-accounts');
        $selected = $this->selectedId ? User::with('roleAssignments.club')->find($this->selectedId) : null;

        return view('identity.accounts', [
            'suggestions' => $this->suggestions(),
            'users' => $this->filtered()->with('roleAssignments.club')->paginate(20),
            'total' => User::count(),
            'selected' => $selected,
            'editable' => $selected && $access->canManageAccount(Auth::user(), $selected),
            'invitation' => $selected?->status === AccountStatus::Invited ? DevMailbox::invitation($selected) : null,
            'assignable' => $access->assignableRoles(Auth::user()),
        ]);
    }

    /** Chaque mot doit se trouver dans le nom, l'e-mail ou le téléphone. @return Builder<User> */
    private function filtered(): Builder
    {
        $query = User::query()
            ->when(Role::tryFrom($this->role), fn ($q, $role) => $q->whereRelation('roleAssignments', 'role', $role))
            ->when(AccountStatus::tryFrom($this->status), fn ($q, $status) => $q->where('status', $status))
            ->orderBy('last_name')->orderBy('id');

        foreach (Str::of($this->search)->squish()->explode(' ')->filter(fn (string $word): bool => $word !== '') as $word) {
            $query->whereAny(['last_name', 'first_name', 'email', 'phone'], 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $query;
    }

    private function selected(): User
    {
        return User::findOrFail($this->selectedId);
    }

    protected function suggest(string $term): iterable
    {
        return $this->filtered()->limit(8)->get()->map(fn (User $user): array => ['label' => $user->full_name, 'hint' => $user->email ?: $user->phone]);
    }
}
