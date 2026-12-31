<div class="space-y-6">
    <x-page-header :title="__('Clubs')" :subtitle="$activeCount.($activeCount > 1 ? ' '.__('clubs actifs') : ' '.__('club actif'))">
        <button type="button" wire:click="export" wire:loading.attr="disabled" class="btn btn-light"><x-icon name="download" />{{ __('Exporter') }}</button>
        <a href="{{ route('clubs.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouveau club') }}</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <x-filters class="mb-5" :active="[$region, $status]">
                <x-slot:search><x-search :placeholder="__('Nom du club, ville…')" :label="__('Rechercher un club')" :$suggestions /></x-slot:search>
                <select wire:model.live="region" aria-label="{{ __('Filtrer par région') }}" class="input">
                    <option value="">{{ __('Toutes les régions') }}</option>
                    @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                </select>
                <select wire:model.live="status" aria-label="{{ __('Filtrer par statut') }}" class="input">
                    <option value="">{{ __('Tous les statuts') }}</option>
                    <option value="actif">{{ __('Actif') }}</option>
                    <option value="desactive">{{ __('Désactivé') }}</option>
                </select>
            </x-filters>
            <div class="table-box">
                <table class="table-list table-tap">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>{{ __('Club') }}</th><th>{{ __('Région') }}</th><th>{{ __('Responsable') }}</th><th class="text-right">{{ __('Licenciés') }}</th><th>{{ __('Statut') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($clubs as $club)
                            <tr wire:key="{{ $club->id }}" @class(['row-selected' => $selectedId === $club->id])>
                                <td class="cell-main">
                                    <button type="button" wire:click="select('{{ $club->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                        <x-club-badge :$club />
                                        <span><span class="block font-bold">{{ $club->name }}</span><span class="block text-sm text-muted">{{ $club->city }} · {{ $club->current_licences_count }} {{ $club->current_licences_count > 1 ? __('licenciés') : __('licencié') }}</span></span>
                                    </button>
                                </td>
                                <td data-label="{{ __('Région') }}">{{ $club->region->name }}</td>
                                <td data-label="{{ __('Responsable') }}">{{ $club->manager?->full_name ?? '—' }}<span class="cell-sub text-sm text-muted">{{ $club->manager?->phone }}</span></td>
                                <td data-label="{{ __('Licenciés') }}" class="text-right font-bold">{{ $club->current_licences_count }}</td>
                                <td class="cell-keep"><x-badge :tone="$club->active ? 'green' : 'gray'">{{ $club->active ? __('Actif') : __('Désactivé') }}</x-badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">{{ __('Aucun club ne correspond.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $clubs->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">{{ __('Choisissez un club pour voir sa fiche.') }}</p>
            @else
                <div class="flex items-center gap-4">
                    <x-club-badge :club="$selected" size="size-16 text-xl" />
                    <div>
                        <h2 class="text-xl font-extrabold">{{ $selected->name }}</h2>
                        <p class="text-sm text-muted">{{ $selected->city }} · {{ $selected->region->name }}</p>
                    </div>
                </div>
                <div class="mt-5 grid grid-cols-2 gap-3">
                    <p class="rounded-xl bg-brand-soft p-3 text-sm text-brand-dark"><strong class="block text-xl">{{ $selected->athletes_count }}</strong>{{ $selected->athletes_count > 1 ? __('Athlètes') : __('Athlète') }}</p>
                    <p class="rounded-xl bg-sky p-3 text-sm text-sky-ink"><strong class="block text-xl">{{ $selected->current_licences_count }}</strong>{{ $selected->current_licences_count > 1 ? __('Licences validées') : __('Licence validée') }}</p>
                </div>
                <h3 class="eyebrow mt-6 mb-2">{{ __('Informations') }}</h3>
                <x-details class="mt-4" :rows="[
                        __('Sigle') => $selected->acronym,
                        __('Responsable') => $selected->manager?->full_name,
                        __('Téléphone') => $selected->manager?->phone,
                        __('E-mail') => $selected->manager?->email,
                        __('Adresse') => $selected->address,
                        __('Création') => $selected->founded_on?->format(__('d/m/Y')),
                        __('Dojo') => $selected->dojo,
                        __('Tatamis') => $selected->tatami_count,
                ]" />
                <div class="mt-6 grid gap-3">
                    <a href="{{ route('clubs.edit', $selected) }}" class="btn btn-primary">{{ __('Modifier') }}</a>
                    @if ($selected->active)
                        <button type="button" wire:click="setActive(false)" wire:confirm="{{ __('Désactiver ce club ? Il n\'apparaîtra plus dans la liste publique.') }}" class="btn btn-danger">{{ __('Désactiver') }}</button>
                    @else
                        <button type="button" wire:click="setActive(true)" class="btn btn-light">{{ __('Réactiver') }}</button>
                    @endif
                </div>
            @endif
        </x-panel>
    </div>
</div>
