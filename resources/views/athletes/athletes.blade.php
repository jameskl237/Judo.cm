<div class="space-y-6">
    <x-page-header :title="__('Athlètes')" :subtitle="$total.($total > 1 ? ' '.__('athlètes enregistrés') : ' '.__('athlète enregistré'))">
        <a href="{{ route('athletes.transfers') }}" class="btn btn-light"><x-icon name="users" />{{ __('Transferts (:pending_transfers)', ['pending_transfers' => $pendingTransfers]) }}</a>
        <a href="{{ route('athletes.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouvel athlète') }}</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <x-filters class="mb-5" :active="[$region]">
                <x-slot:search><x-search :placeholder="__('Nom, prénom…')" :label="__('Rechercher un athlète')" :$suggestions /></x-slot:search>
                @if ($regions)
                    <select wire:model.live="region" aria-label="{{ __('Filtrer par région') }}" class="input">
                        <option value="">{{ __('Toutes les régions') }}</option>
                        @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                    </select>
                @endif
            </x-filters>
            <div class="table-box">
                <table class="table-list table-tap">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>{{ __('Athlète') }}</th><th>{{ __('Âge') }}</th><th>{{ __('Poids') }}</th><th>{{ __('Grade') }}</th><th>{{ __('Licence') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($athletes as $athlete)
                            <tr wire:key="{{ $athlete->id }}" @class(['row-selected' => $selectedId === $athlete->id])>
                                <td class="cell-main">
                                    <button type="button" wire:click="select('{{ $athlete->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                        <x-athlete-photo :$athlete />
                                        <span><span class="block font-bold">{{ $athlete->full_name }}</span><span class="block text-sm text-muted">{{ $athlete->club->name }} · {{ $athlete->club->region->name }}</span></span>
                                    </button>
                                </td>
                                <td data-label="{{ __('Âge') }}">{{ ($ageCategory($athlete)?->name ? __($ageCategory($athlete)?->name) : '—') }}</td>
                                <td data-label="{{ __('Poids') }}" class="whitespace-nowrap">{{ $athlete->sex === App\Enums\Sex::Male ? __('H') : __('F') }} · {{ $athlete->weightCategory?->label ?? '—' }}</td>
                                <td data-label="{{ __('Grade') }}" class="whitespace-nowrap">{{ __($athlete->grade->name) }}</td>
                                <td class="cell-keep">@if ($athlete->currentLicence) <x-licence-status :status="$athlete->currentLicence->currentStatus()" /> @else — @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">{{ __('Aucun athlète ne correspond.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $athletes->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">{{ __('Choisissez un athlète pour voir sa fiche.') }}</p>
            @else
                <div class="flex items-center gap-4">
                    <x-athlete-photo :athlete="$selected" size="size-16 text-xl" />
                    <div>
                        <h2 class="text-xl font-extrabold">{{ $selected->full_name }}</h2>
                        <p class="text-sm text-muted">{{ $selected->club->name }} · {{ $selected->club->region->name }}</p>
                    </div>
                </div>
                <h3 class="eyebrow mt-6 mb-2">{{ __('Profil') }}</h3>
                <x-details class="mt-4" :rows="[
                        __('Naissance') => $selected->birth_date->format(__('d/m/Y')),
                        __('Sexe') => $selected->sex->personLabel(),
                        __('Catégorie d’âge') => __($ageCategory($selected)?->name),
                        __('Catégorie de poids') => $selected->weightCategory?->label,
                        __('Grade') => __(':grade · ceinture :lower', ['grade' => __($selected->grade->name), 'lower' => Str::lower(__($selected->grade->belt))]),
                        __('Compte') => $selected->user?->email,
                        __('Consentement') => $selected->consented_at->format(__('d/m/Y')),
                        ...($selected->guardian_name ? [
                            __('Parent ou tuteur') => $selected->guardian_name,
                            __('Accord parental') => $selected->guardian_consented_at?->format(__('d/m/Y')),
                        ] : []),
                ]" />
                <div class="mt-6 grid gap-3">
                    <a href="{{ route('athletes.edit', $selected) }}" class="btn btn-primary">{{ __('Modifier') }}</a>
                    @if ($selected->currentLicence)
                        <a href="{{ route('licences', ['licence' => $selected->currentLicence->id]) }}" class="btn btn-light">{{ __('Voir la licence') }}</a>
                    @else
                        <a href="{{ route('licences.create', ['athlete' => $selected->id]) }}" class="btn btn-light">{{ __('Demander une licence') }}</a>
                    @endif
                    @if ($selected->pendingTransfer)
                        <a href="{{ route('athletes.transfers', ['transfert' => $selected->pendingTransfer->id]) }}" class="btn btn-light">{{ __('Transfert en cours vers :to_club', ['to_club' => $selected->pendingTransfer->toClub->name]) }}</a>
                    @else
                        <a href="{{ route('athletes.transfer', $selected) }}" class="btn btn-light">{{ __('Transférer vers un autre club') }}</a>
                    @endif
                    <a href="{{ route('judokas.show', $selected) }}" class="btn btn-light">{{ __('Fiche publique') }}</a>
                </div>
                @can('manage-accounts')
                    <form wire:submit="linkAccount" @if ($selected->user) wire:confirm="{{ __('Retirer à ce compte l\'accès à la fiche ?') }}" @endif class="mt-6 space-y-3 border-t border-line pt-5">
                        @if ($selected->user)
                            <button class="btn btn-light w-full">{{ __('Détacher le compte') }}</button>
                        @else
                            <x-field name="account_email" :label="__('Compte de l’athlète')" type="email" :hint="__('Le compte doit avoir le rôle « Athlète ». Il pourra changer sa photo.')" required />
                            <button class="btn btn-light w-full">{{ __('Lier ce compte') }}</button>
                        @endif
                    </form>
                @endcan
            @endif
        </x-panel>
    </div>
</div>
