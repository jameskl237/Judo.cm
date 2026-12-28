<div class="space-y-6">
    <x-page-header title="Athlètes" :subtitle="$total.($total > 1 ? ' athlètes enregistrés' : ' athlète enregistré')">
        <a href="{{ route('athletes.transfers') }}" class="btn btn-light"><x-icon name="users" />Transferts ({{ $pendingTransfers }})</a>
        <a href="{{ route('athletes.create') }}" class="btn btn-primary"><x-icon name="plus" />Nouvel athlète</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <div class="mb-5 flex flex-wrap gap-3">
                <x-search placeholder="Nom, prénom…" label="Rechercher un athlète" />
                @if ($regions)
                    <select wire:model.live="region" aria-label="Filtrer par région" class="input w-auto">
                        <option value="">Toutes les régions</option>
                        @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                    </select>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>Athlète</th><th class="hidden md:table-cell">Âge</th><th class="hidden sm:table-cell">Poids</th><th class="hidden md:table-cell">Grade</th><th>Licence</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($athletes as $athlete)
                            <tr wire:key="{{ $athlete->id }}" @class(['row-selected' => $selectedId === $athlete->id])>
                                <td>
                                    <button type="button" wire:click="select('{{ $athlete->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                        <x-athlete-photo :$athlete />
                                        <span><span class="block font-bold">{{ $athlete->full_name }}</span><span class="block text-sm text-muted">{{ $athlete->club->name }} · {{ $athlete->club->region->name }}</span></span>
                                    </button>
                                </td>
                                <td class="hidden md:table-cell">{{ $ageCategory($athlete)?->name ?? '—' }}</td>
                                <td class="hidden whitespace-nowrap sm:table-cell">{{ $athlete->sex === App\Enums\Sex::Male ? 'H' : 'F' }} · {{ $athlete->weightCategory?->label ?? '—' }}</td>
                                <td class="hidden md:table-cell">{{ $athlete->grade->name }}</td>
                                <td>@if ($athlete->currentLicence) <x-licence-status :status="$athlete->currentLicence->currentStatus()" /> @else — @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">Aucun athlète ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $athletes->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">Choisissez un athlète pour voir sa fiche.</p>
            @else
                <div class="flex items-center gap-4">
                    <x-athlete-photo :athlete="$selected" size="size-16 text-xl" />
                    <div>
                        <h2 class="text-xl font-extrabold">{{ $selected->full_name }}</h2>
                        <p class="text-sm text-muted">{{ $selected->club->name }} · {{ $selected->club->region->name }}</p>
                    </div>
                </div>
                <h3 class="eyebrow mt-6 mb-2">Profil</h3>
                <x-details class="mt-4" :rows="[
                        'Naissance' => $selected->birth_date->format('d/m/Y'),
                        'Sexe' => $selected->sex->personLabel(),
                        'Catégorie d’âge' => $ageCategory($selected)?->name,
                        'Catégorie de poids' => $selected->weightCategory?->label,
                        'Grade' => $selected->grade->name.' · ceinture '.Str::lower($selected->grade->belt),
                        'Compte' => $selected->user?->email,
                        'Consentement' => $selected->consented_at->format('d/m/Y'),
                        ...($selected->guardian_name ? [
                            'Parent ou tuteur' => $selected->guardian_name,
                            'Accord parental' => $selected->guardian_consented_at?->format('d/m/Y'),
                        ] : []),
                ]" />
                <div class="mt-6 grid gap-3">
                    <a href="{{ route('athletes.edit', $selected) }}" class="btn btn-primary">Modifier</a>
                    @if ($selected->currentLicence)
                        <a href="{{ route('licences', ['licence' => $selected->currentLicence->id]) }}" class="btn btn-light">Voir la licence</a>
                    @else
                        <a href="{{ route('licences.create', ['athlete' => $selected->id]) }}" class="btn btn-light">Demander une licence</a>
                    @endif
                    @if ($selected->pendingTransfer)
                        <a href="{{ route('athletes.transfers', ['transfert' => $selected->pendingTransfer->id]) }}" class="btn btn-light">Transfert en cours vers {{ $selected->pendingTransfer->toClub->name }}</a>
                    @else
                        <a href="{{ route('athletes.transfer', $selected) }}" class="btn btn-light">Transférer vers un autre club</a>
                    @endif
                    <a href="{{ route('judokas.show', $selected) }}" class="btn btn-light">Fiche publique</a>
                </div>
                @can('manage-accounts')
                    <form wire:submit="linkAccount" class="mt-6 space-y-3 border-t border-line pt-5">
                        @if ($selected->user)
                            <button class="btn btn-light w-full" wire:confirm="Retirer à ce compte l'accès à la fiche ?">Détacher le compte</button>
                        @else
                            <x-field name="account_email" label="Compte de l’athlète" type="email" hint="Le compte doit avoir le rôle « Athlète ». Il pourra changer sa photo." required />
                            <button class="btn btn-light w-full">Lier ce compte</button>
                        @endif
                    </form>
                @endcan
            @endif
        </x-panel>
    </div>
</div>
