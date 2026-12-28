<div class="space-y-6">
    <x-page-header title="Comptes et rôles" :subtitle="$total.($total > 1 ? ' comptes' : ' compte')">
        <a href="{{ route('accounts.invite') }}" class="btn btn-primary"><x-icon name="plus" />Inviter un compte</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <div class="mb-5 flex flex-wrap gap-3">
                <x-search placeholder="Nom, e-mail ou téléphone…" label="Rechercher un compte" />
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
                <table class="table-list">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>Compte</th><th class="hidden sm:table-cell">Rôles</th><th class="hidden md:table-cell">Rattachement · connexion</th><th>Statut</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($users as $user)
                            <tr wire:key="{{ $user->id }}" @class(['row-selected' => $selectedId === $user->id])>
                                <td>
                                    <button type="button" wire:click="select('{{ $user->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                        <x-avatar :initials="$user->initials" />
                                        <span class="min-w-0"><span class="block font-bold">{{ $user->full_name }}</span><span class="block text-sm break-all text-muted">{{ $user->email }}</span></span>
                                    </button>
                                </td>
                                <td class="hidden sm:table-cell"><div class="flex flex-wrap gap-1">
                                    @foreach ($user->roles() as $userRole)
                                        <x-badge :dot="false" :tone="$userRole->isFederal() ? 'yellow' : 'gray'">{{ $userRole->label() }}</x-badge>
                                    @endforeach
                                </div></td>
                                <td class="hidden text-sm text-muted md:table-cell"><span class="block text-ink">{{ $user->roleAssignments->map(fn ($a) => $a->club?->name)->filter()->unique()->implode(', ') ?: ($user->isFederal() ? 'Fédération' : '—') }}</span>{{ $user->last_login_at?->diffForHumans() ?? 'Jamais' }}</td>
                                <td><x-badge :tone="match ($user->status) { App\Enums\AccountStatus::Active => 'green', App\Enums\AccountStatus::Invited => 'yellow', default => 'gray' }">{{ $user->status->label() }}</x-badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-muted">Aucun compte ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $users->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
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
                @if ($invitation)
                    <p class="mt-4 rounded-xl bg-sky p-4 text-sm text-sky-ink">Mode test, aucun e-mail n'est envoyé. <a href="{{ $invitation }}" class="font-bold underline">Lien d'activation</a> à ouvrir dans une fenêtre privée.</p>
                @endif
                <h3 class="eyebrow mt-6 mb-2">Droits de ce compte</h3>
                <x-details :rows="collect(App\Enums\Module::cases())->mapWithKeys(fn ($module) => [$module->label() => match (collect($selected->roles())->max(fn ($role) => $role->level($module)->value)) { 3 => 'Gère', 2 => 'Son périmètre', 1 => 'Consulte', default => '—' }])" />
            @endif
        </x-panel>
    </div>
</div>
