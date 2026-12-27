<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">Comptes et rôles</h1>
            <p class="mt-1 text-muted">{{ $total }} {{ $total > 1 ? 'comptes' : 'compte' }}</p>
        </div>
        <a href="{{ route('accounts.invite') }}" class="btn btn-primary">+ Inviter un compte</a>
    </div>
    <x-status />
    <div class="grid items-start gap-6 xl:grid-cols-[1fr_24rem]">
        <section class="card">
            <div class="mb-5 flex flex-wrap gap-3">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nom, e-mail ou téléphone…" aria-label="Rechercher un compte" class="input min-w-56 flex-1">
                <select wire:model.live="role" aria-label="Filtrer par rôle" class="input w-auto">
                    <option value="">Tous les rôles</option>
                    @foreach (App\Enums\Role::cases() as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="status" aria-label="Filtrer par statut" class="input w-auto">
                    <option value="">Tous les statuts</option>
                    @foreach (App\Enums\AccountStatus::cases() as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th class="p-3">Compte</th><th class="p-3">Rôles</th><th class="p-3">Connexion</th><th class="p-3">Statut</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($users as $user)
                            <tr wire:key="{{ $user->id }}" @class(['bg-brand-soft' => $selectedId === $user->id])>
                                <td class="p-3">
                                    <button type="button" wire:click="select('{{ $user->id }}')" class="text-left hover:underline">
                                        <span class="block font-bold">{{ $user->full_name }}</span>
                                        <span class="block text-sm text-muted">{{ $user->email }}</span>
                                    </button>
                                </td>
                                <td class="p-3"><div class="flex flex-wrap gap-1">
                                    @foreach ($user->roles() as $userRole)
                                        <span class="rounded-full bg-paper px-3 py-1 text-xs font-semibold">{{ $userRole->label() }}</span>
                                    @endforeach
                                </div></td>
                                <td class="p-3 text-sm whitespace-nowrap text-muted">{{ $user->last_login_at?->diffForHumans() ?? 'Jamais' }}</td>
                                <td class="p-3"><span @class([
                                    'rounded-full px-3 py-1 text-xs font-semibold whitespace-nowrap',
                                    'bg-brand-soft text-brand-dark' => $user->status === App\Enums\AccountStatus::Active,
                                    'bg-warm text-warm-ink' => $user->status === App\Enums\AccountStatus::Invited,
                                    'bg-line text-muted' => $user->status === App\Enums\AccountStatus::Disabled,
                                ])>{{ $user->status->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-muted">Aucun compte ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $users->links() }}</div>
        </section>
        <section class="card">
            @if (! $selected)
                <p class="text-muted">Choisissez un compte pour voir ses rôles.</p>
            @else
                <h2 class="text-xl font-extrabold">Rôles de « {{ $selected->full_name }} »</h2>
                <p class="mt-1 mb-4 text-sm text-muted">Un compte peut cumuler plusieurs rôles.</p>
                @if ($editable)
                    <form wire:submit="saveRoles" wire:key="roles-{{ $selected->id }}">
                        <x-role-picker :$assignable />
                        <button class="btn btn-primary mt-6 w-full">Enregistrer</button>
                    </form>
                    <div class="mt-3 grid gap-3">
                        <button type="button" wire:click="resetAccess" wire:confirm="Déconnecter ce compte partout et lui envoyer un nouveau lien d'activation ?" class="btn btn-light">
                            {{ $selected->status === App\Enums\AccountStatus::Invited ? "Renvoyer l'invitation" : "Réinitialiser l'accès" }}
                        </button>
                        @if ($selected->status === App\Enums\AccountStatus::Disabled)
                            <button type="button" wire:click="enable" class="btn btn-light">Réactiver le compte</button>
                        @else
                            <button type="button" wire:click="disable" wire:confirm="Désactiver ce compte ? La personne sera déconnectée partout." class="btn btn-danger">Désactiver le compte</button>
                        @endif
                    </div>
                @else
                    <p class="font-semibold">{{ implode(', ', array_map(fn ($r) => $r->label(), $selected->roles())) }}</p>
                    <p class="mt-3 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">
                        {{ $selected->is(auth()->user()) ? 'Vous ne pouvez pas modifier vos propres rôles.' : 'Seul un administrateur peut modifier un compte fédéral.' }}
                    </p>
                @endif
            @endif
        </section>
    </div>
</div>
