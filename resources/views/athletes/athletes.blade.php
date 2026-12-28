<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">Athlètes</h1>
            <p class="mt-1 text-muted">{{ $total }} {{ $total > 1 ? 'athlètes enregistrés' : 'athlète enregistré' }}</p>
        </div>
        <a href="{{ route('athletes.create') }}" class="btn btn-primary">+ Nouvel athlète</a>
    </div>
    <x-status />
    <div class="grid items-start gap-6 xl:grid-cols-[1fr_24rem]">
        <section class="card min-w-0">
            <div class="mb-5 flex flex-wrap gap-3">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nom, prénom…" aria-label="Rechercher un athlète" class="input min-w-56 flex-1">
                @if ($regions)
                    <select wire:model.live="region" aria-label="Filtrer par région" class="input w-auto">
                        <option value="">Toutes les régions</option>
                        @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                    </select>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th class="p-3">Athlète</th><th class="p-3">Âge</th><th class="p-3">Poids</th><th class="p-3">Grade</th><th class="p-3">Licence</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($athletes as $athlete)
                            <tr wire:key="{{ $athlete->id }}" @class(['bg-brand-soft' => $selectedId === $athlete->id])>
                                <td class="p-3">
                                    <button type="button" wire:click="select('{{ $athlete->id }}')" class="flex items-center gap-3 text-left hover:underline">
                                        <x-athlete-photo :$athlete />
                                        <span><span class="block font-bold">{{ $athlete->full_name }}</span><span class="block text-sm text-muted">{{ $athlete->club->name }} · {{ $athlete->club->region->name }}</span></span>
                                    </button>
                                </td>
                                <td class="p-3">{{ $ageCategory($athlete)?->name ?? '—' }}</td>
                                <td class="p-3 whitespace-nowrap">{{ $athlete->sex === App\Enums\Sex::Male ? 'H' : 'F' }} · {{ $athlete->weightCategory?->label ?? '—' }}</td>
                                <td class="p-3">{{ $athlete->grade->name }}</td>
                                <td class="p-3">@if ($athlete->currentLicence) <x-licence-status :status="$athlete->currentLicence->currentStatus()" /> @else — @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">Aucun athlète ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $athletes->links() }}</div>
        </section>
        <section class="card">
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
                <dl class="divide-y divide-line border-y border-line text-sm">
                    @foreach ([
                        'Naissance' => $selected->birth_date->format('d/m/Y'),
                        'Sexe' => $selected->sex->personLabel(),
                        "Catégorie d'âge" => $ageCategory($selected)?->name,
                        'Catégorie de poids' => $selected->weightCategory?->label,
                        'Grade' => $selected->grade->name.' · ceinture '.Str::lower($selected->grade->belt),
                        'Consentement' => $selected->consented_at->format('d/m/Y'),
                        ...($selected->guardian_name ? [
                            'Parent ou tuteur' => $selected->guardian_name,
                            'Accord parental' => $selected->guardian_consented_at?->format('d/m/Y'),
                        ] : []),
                    ] as $label => $value)
                        <div class="flex justify-between gap-4 py-3"><dt class="text-muted">{{ $label }}</dt><dd class="min-w-0 text-right font-semibold break-words">{{ $value ?? '—' }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-6 grid gap-3">
                    <a href="{{ route('athletes.edit', $selected) }}" class="btn btn-primary">Modifier</a>
                    @if ($selected->currentLicence)
                        <a href="{{ route('licences', ['licence' => $selected->currentLicence->id]) }}" class="btn btn-light">Voir la licence</a>
                    @else
                        <a href="{{ route('licences.create', ['athlete' => $selected->id]) }}" class="btn btn-light">Demander une licence</a>
                    @endif
                    <a href="{{ route('judokas.show', $selected) }}" class="btn btn-light">Fiche publique</a>
                </div>
            @endif
        </section>
    </div>
</div>
