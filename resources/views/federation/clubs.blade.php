<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">Clubs</h1>
            <p class="mt-1 text-muted">{{ $activeCount }} {{ $activeCount > 1 ? 'clubs actifs' : 'club actif' }}</p>
        </div>
        <a href="{{ route('clubs.create') }}" class="btn btn-primary">+ Nouveau club</a>
    </div>
    <x-status />
    <div class="grid items-start gap-6 xl:grid-cols-[1fr_24rem]">
        <section class="card min-w-0">
            <div class="mb-5 flex flex-wrap gap-3">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nom du club, ville…" aria-label="Rechercher un club" class="input min-w-56 flex-1">
                <select wire:model.live="region" aria-label="Filtrer par région" class="input w-auto">
                    <option value="">Toutes les régions</option>
                    @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                </select>
                <select wire:model.live="status" aria-label="Filtrer par statut" class="input w-auto">
                    <option value="">Tous les statuts</option>
                    <option value="actif">Actif</option>
                    <option value="desactive">Désactivé</option>
                </select>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th class="p-3">Club</th><th class="p-3">Région</th><th class="p-3">Responsable</th><th class="p-3">Statut</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($clubs as $club)
                            <tr wire:key="{{ $club->id }}" @class(['bg-brand-soft' => $selectedId === $club->id])>
                                <td class="p-3">
                                    <button type="button" wire:click="select('{{ $club->id }}')" class="flex items-center gap-3 text-left hover:underline">
                                        <x-club-badge :$club />
                                        <span><span class="block font-bold">{{ $club->name }}</span><span class="block text-sm text-muted">{{ $club->city }}</span></span>
                                    </button>
                                </td>
                                <td class="p-3">{{ $club->region->name }}</td>
                                <td class="p-3">{{ $club->manager?->full_name ?? '—' }}<span class="block text-sm text-muted">{{ $club->manager?->phone }}</span></td>
                                <td class="p-3"><span @class([
                                    'rounded-full px-3 py-1 text-xs font-semibold whitespace-nowrap',
                                    'bg-brand-soft text-brand-dark' => $club->active,
                                    'bg-line text-muted' => ! $club->active,
                                ])>{{ $club->active ? 'Actif' : 'Désactivé' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-muted">Aucun club ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $clubs->links() }}</div>
        </section>
        <section class="card">
            @if (! $selected)
                <p class="text-muted">Choisissez un club pour voir sa fiche.</p>
            @else
                <div class="flex items-center gap-4">
                    <x-club-badge :club="$selected" size="size-16 text-xl" />
                    <div>
                        <h2 class="text-xl font-extrabold">{{ $selected->name }}</h2>
                        <p class="text-sm text-muted">{{ $selected->city }} · {{ $selected->region->name }}</p>
                    </div>
                </div>
                <h3 class="eyebrow mt-6 mb-2">Informations</h3>
                <dl class="divide-y divide-line border-y border-line text-sm">
                    @foreach ([
                        'Sigle' => $selected->acronym,
                        'Responsable' => $selected->manager?->full_name,
                        'Téléphone' => $selected->manager?->phone,
                        'E-mail' => $selected->manager?->email,
                        'Adresse' => $selected->address,
                        'Création' => $selected->founded_on?->format('d/m/Y'),
                        'Dojo' => $selected->dojo,
                        'Tatamis' => $selected->tatami_count,
                    ] as $label => $value)
                        <div class="flex justify-between gap-4 py-3"><dt class="text-muted">{{ $label }}</dt><dd class="min-w-0 text-right font-semibold break-words">{{ $value ?? '—' }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-6 grid gap-3">
                    <a href="{{ route('clubs.edit', $selected) }}" class="btn btn-primary">Modifier</a>
                    @if ($selected->active)
                        <button type="button" wire:click="setActive(false)" wire:confirm="Désactiver ce club ? Il n'apparaîtra plus dans la liste publique." class="btn btn-danger">Désactiver</button>
                    @else
                        <button type="button" wire:click="setActive(true)" class="btn btn-light">Réactiver</button>
                    @endif
                </div>
            @endif
        </section>
    </div>
</div>
