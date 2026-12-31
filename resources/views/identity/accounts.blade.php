<div class="space-y-6">
    <x-page-header :title="__('Comptes et rôles')" :subtitle="$total.($total > 1 ? ' '.__('comptes') : ' '.__('compte'))">
        <a href="{{ route('accounts.invite') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Inviter un compte') }}</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <x-filters class="mb-5" :active="[$role, $status]">
                <x-slot:search><x-search :placeholder="__('Nom, e-mail ou téléphone…')" :label="__('Rechercher un compte')" :$suggestions /></x-slot:search>
                <select wire:model.live="role" aria-label="{{ __('Filtrer par rôle') }}" class="input">
                    <option value="">{{ __('Tous les rôles') }}</option>
                    @foreach (App\Enums\Role::cases() as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="status" aria-label="{{ __('Filtrer par statut') }}" class="input">
                    <option value="">{{ __('Tous les statuts') }}</option>
                    @foreach (App\Enums\AccountStatus::cases() as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
            </x-filters>
            <div class="table-box">
                <table class="table-list table-tap">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>{{ __('Compte') }}</th><th>{{ __('Rôles') }}</th><th>{{ __('Rattachement · connexion') }}</th><th>{{ __('Statut') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($users as $user)
                            <tr wire:key="{{ $user->id }}" @class(['row-selected' => $selectedId === $user->id])>
                                <td class="cell-main">
                                    <button type="button" wire:click="select('{{ $user->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                        <x-avatar :initials="$user->initials" />
                                        <span class="min-w-0"><span class="block font-bold">{{ $user->full_name }}</span><span class="block text-sm wrap-anywhere text-muted">{{ $user->email }}</span></span>
                                    </button>
                                </td>
                                <td><div class="flex flex-wrap gap-1">
                                    @foreach ($user->roles() as $userRole)
                                        <x-badge :dot="false" :tone="$userRole->isFederal() ? 'yellow' : 'gray'">{{ $userRole->label() }}</x-badge>
                                    @endforeach
                                </div></td>
                                <td data-label="{{ __('Rattachement') }}" class="text-sm text-muted"><span class="cell-lead text-ink">{{ $user->roleAssignments->map(fn ($a) => $a->club?->name)->filter()->unique()->implode(', ') ?: ($user->isFederal() ? __('Fédération') : '—') }}</span>{{ $user->last_login_at?->diffForHumans() ?? __('Jamais') }}</td>
                                <td class="cell-keep"><x-badge :tone="match ($user->status) { App\Enums\AccountStatus::Active => 'green', App\Enums\AccountStatus::Invited => 'yellow', default => 'gray' }">{{ $user->status->label() }}</x-badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-muted">{{ __('Aucun compte ne correspond.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $users->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">{{ __('Choisissez un compte pour voir ses rôles.') }}</p>
            @else
                <h2 class="text-xl font-extrabold">{{ __('Rôles de « :full_name »', ['full_name' => $selected->full_name]) }}</h2>
                <p class="mt-1 mb-4 text-sm text-muted">{{ __('Un compte peut cumuler plusieurs rôles.') }}</p>
                @if ($editable)
                    <form wire:submit="saveRoles" wire:key="roles-{{ $selected->id }}">
                        <x-role-picker :$assignable />
                        <button class="btn btn-primary mt-6 w-full">{{ __('Enregistrer') }}</button>
                    </form>
                    <div class="mt-3 grid gap-3">
                        <button type="button" wire:click="resetAccess" wire:confirm="{{ __('Déconnecter ce compte partout et lui envoyer un nouveau lien d\'activation ?') }}" class="btn btn-light">
                            {{ $selected->status === App\Enums\AccountStatus::Invited ? __('Renvoyer l\'invitation') : __('Réinitialiser l\'accès') }}
                        </button>
                        @if ($selected->status === App\Enums\AccountStatus::Disabled)
                            <button type="button" wire:click="enable" class="btn btn-light">{{ __('Réactiver le compte') }}</button>
                        @else
                            <button type="button" wire:click="disable" wire:confirm="{{ __('Désactiver ce compte ? La personne sera déconnectée partout.') }}" class="btn btn-danger">{{ __('Désactiver le compte') }}</button>
                        @endif
                    </div>
                @else
                    <p class="font-semibold">{{ implode(', ', array_map(fn ($r) => $r->label(), $selected->roles())) }}</p>
                    <p class="mt-3 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">
                        {{ $selected->is(auth()->user()) ? __('Vous ne pouvez pas modifier vos propres rôles.') : __('Seul un administrateur peut modifier un compte fédéral.') }}
                    </p>
                @endif
                @if ($invitation)
                    <p class="mt-4 rounded-xl bg-sky p-4 text-sm text-sky-ink">{{ __('Mode test, aucun e-mail n\'est envoyé.') }} <a href="{{ $invitation }}" class="font-bold underline">{{ __('Lien d\'activation') }}</a> {{ __('à ouvrir dans une fenêtre privée.') }}</p>
                @endif
                <h3 class="eyebrow mt-6 mb-2">{{ __('Droits de ce compte') }}</h3>
                <x-details :rows="collect(App\Enums\Module::cases())->mapWithKeys(fn ($module) => [$module->label() => match (collect($selected->roles())->max(fn ($role) => $role->level($module)->value)) { 3 => __('Gère'), 2 => __('Son périmètre'), 1 => __('Consulte'), default => '—' }])" />
            @endif
        </x-panel>
    </div>
</div>
