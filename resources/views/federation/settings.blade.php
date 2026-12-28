@php
    $labels = [
        'name' => 'Nom', 'code' => 'Code', 'belt' => 'Ceinture', 'min_age' => 'Âge min.', 'max_age' => 'Âge max.', 'ranked' => 'Classement national',
        'age_category_id' => "Catégorie d'âge", 'sex' => 'Sexe', 'limit_kg' => 'Limite (kg)', 'is_over' => 'Au-dessus (+)',
    ];
    $menu = ['saisons' => 'Saisons et tarifs'] + array_column(array_map(fn ($l) => [$l->value, $l->label()], App\Enums\ReferenceList::cases()), 1, 0);
@endphp
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Paramètres</h1>
        <p class="mt-1 text-muted">Ces réglages s'appliquent à toute la plateforme</p>
    </div>
    <x-status />
    @unless ($editable)
        <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">Consultation seule : un administrateur peut modifier ces réglages.</p>
    @endunless
    @error('season') <p role="alert" class="text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
    <div class="grid items-start gap-6 xl:grid-cols-[16rem_1fr]">
        <nav class="card flex gap-1 overflow-x-auto xl:flex-col" aria-label="Sections des paramètres">
            @foreach ($menu as $key => $label)
                <a href="{{ route('settings', $key) }}" @if ($section === $key) aria-current="page" @endif
                    class="rounded-xl px-4 py-3 font-medium whitespace-nowrap text-muted hover:bg-paper aria-[current]:bg-brand-soft aria-[current]:font-bold aria-[current]:text-brand-dark">{{ $label }}</a>
            @endforeach
        </nav>
        @if ($list)
            <form wire:submit="saveRows" class="card min-w-0">
                <h2 class="text-xl font-extrabold">{{ $list->label() }}</h2>
                <p class="mt-1 mb-5 text-sm text-muted">Une ligne ne se supprime pas : désactivez-la pour ne plus la proposer.</p>
                @error('rows') <p role="alert" class="mb-3 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                <fieldset @disabled(! $editable) class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="eyebrow border-b border-line"><tr>
                            @foreach ($columns as $column) <th class="p-3">{{ $labels[$column] }}</th> @endforeach
                            <th class="p-3">Active</th><th><span class="sr-only">Retirer</span></th>
                        </tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $index => $row)
                                <tr wire:key="{{ $row['id'] ?? 'nouvelle-'.$index }}">
                                    @foreach ([...$columns, 'active'] as $column)
                                        @php($model = "rows.$index.$column")
                                        @php($aria = ($labels[$column] ?? 'Active').', ligne '.($index + 1))
                                        <td class="p-2 align-top">
                                            @if (in_array($column, ['ranked', 'is_over', 'active'], true))
                                                <input type="checkbox" wire:model="{{ $model }}" aria-label="{{ $aria }}" class="mt-3 ml-1 size-5 accent-brand">
                                            @elseif ($column === 'age_category_id')
                                                <select wire:model="{{ $model }}" aria-label="{{ $aria }}" class="input min-w-40">
                                                    <option value="">Choisir…</option>
                                                    @foreach ($ageCategories as $category) <option value="{{ $category->id }}">{{ $category->name }}</option> @endforeach
                                                </select>
                                            @elseif ($column === 'sex')
                                                <select wire:model="{{ $model }}" aria-label="{{ $aria }}" class="input min-w-32">
                                                    @foreach (App\Enums\Sex::cases() as $sex) <option value="{{ $sex->value }}">{{ $sex->label() }}</option> @endforeach
                                                </select>
                                            @else
                                                <input type="{{ in_array($column, ['min_age', 'max_age', 'limit_kg'], true) ? 'number' : 'text' }}" wire:model="{{ $model }}" aria-label="{{ $aria }}" class="input min-w-24">
                                            @endif
                                            @error($model) <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                                        </td>
                                    @endforeach
                                    <td class="p-2 align-top">
                                        @unless ($row['id'])
                                            <button type="button" wire:click="removeRow({{ $index }})" class="link mt-3 text-sm">Retirer</button>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </fieldset>
                @if ($editable)
                    <div class="mt-6 flex flex-wrap justify-between gap-3">
                        <button type="button" wire:click="addRow" class="btn btn-light"><x-icon name="plus" />Ajouter une ligne</button>
                        <button class="btn btn-primary" wire:loading.attr="disabled">Enregistrer</button>
                    </div>
                @endif
            </form>
        @else
            <div class="min-w-0 space-y-6">
                <section class="card">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <h2 class="text-xl font-extrabold">Saisons</h2>
                        @if ($editable && ! $seasons->contains(fn ($s) => $s->starts_on->isFuture()))
                            <button type="button" wire:click="prepareNextSeason" class="btn btn-light">Préparer la saison suivante</button>
                        @endif
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @forelse ($seasons as $season)
                            <button type="button" wire:key="{{ $season->id }}" wire:click="selectSeason('{{ $season->id }}')" aria-pressed="{{ $seasonId === $season->id ? 'true' : 'false' }}"
                                class="rounded-full border border-line px-4 py-2 text-sm font-semibold text-muted aria-pressed:border-brand/40 aria-pressed:bg-brand-soft aria-pressed:text-brand-dark">
                                {{ $season->name }}{{ $season->isCurrent() ? ' · en cours' : ($season->isOver() ? ' · terminée' : ' · à venir') }}
                            </button>
                        @empty
                            <p class="text-muted">Aucune saison. Chargez d'abord les données de référence.</p>
                        @endforelse
                    </div>
                    @if ($selected = $seasons->firstWhere('id', $seasonId))
                        <form wire:submit="saveSeason" class="mt-6">
                            <fieldset @disabled(! $editable || $selected->isOver()) class="flex flex-wrap items-start gap-4">
                                <x-field name="starts_on" label="Début" type="date" required />
                                <x-field name="ends_on" label="Fin (les licences expirent)" type="date" required />
                                @if ($editable && ! $selected->isOver()) <button class="btn btn-light mt-6.5">Enregistrer les dates</button> @endif
                            </fieldset>
                        </form>
                    @endif
                </section>
                @if ($selected)
                    <form wire:submit="saveFees" class="card">
                        <h2 class="mb-4 text-xl font-extrabold">Tarifs {{ $selected->name }}</h2>
                        <fieldset @disabled(! $editable || $selected->isOver()) class="overflow-x-auto">
                            <table class="w-full text-left">
                                <thead class="eyebrow border-b border-line"><tr><th class="p-3">Élément</th><th class="p-3">Montant (FCFA)</th><th class="p-3">Application</th><th class="p-3">Actif</th></tr></thead>
                                <tbody class="divide-y divide-line">
                                    @foreach (App\Enums\FeeType::cases() as $type)
                                        <tr wire:key="{{ $seasonId }}-{{ $type->value }}">
                                            <td class="p-3 font-bold">{{ $type->label() }}</td>
                                            <td class="p-3">
                                                <input type="number" min="0" wire:model="fees.{{ $type->value }}.amount" aria-label="Montant, {{ $type->label() }}" class="input w-40">
                                                @error("fees.{$type->value}.amount") <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                                            </td>
                                            <td class="p-3 text-sm text-muted">{{ $type->hint() }}</td>
                                            <td class="p-3"><input type="checkbox" wire:model="fees.{{ $type->value }}.active" aria-label="Actif, {{ $type->label() }}" class="size-5 accent-brand"></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </fieldset>
                        @if ($editable && ! $selected->isOver()) <button class="btn btn-primary mt-6">Enregistrer les tarifs</button> @endif
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>
