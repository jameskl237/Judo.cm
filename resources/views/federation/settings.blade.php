@php
    $labels = [
        'name' => __('Nom'), 'code' => __('Code'), 'belt' => __('Ceinture'), 'min_age' => __('Âge min.'), 'max_age' => __('Âge max.'), 'ranked' => __('Classement national'),
        'age_category_id' => __('Catégorie d\'âge'), 'sex' => __('Sexe'), 'limit_kg' => __('Limite (kg)'), 'is_over' => __('Au-dessus (+)'),
        'points_1' => __('1er'), 'points_2' => __('2e'), 'points_3' => __('3e'), 'points_5' => __('5e'), 'points_7' => __('7e'), 'valid_months' => __('Validité (mois)'),
    ];
    $menu = ['saisons' => __('Saisons et tarifs')] + array_column(array_map(fn ($l) => [$l->value, $l->label()], App\Enums\ReferenceList::cases()), 1, 0) + [App\Livewire\Federation\Settings::RULES => __('Règles de combat')];
    $scale = $list === App\Enums\ReferenceList::CompetitionLevels;
@endphp
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('Paramètres') }}</h1>
        <p class="mt-1 text-muted">{{ __('Ces réglages s\'appliquent à toute la plateforme') }}</p>
    </div>
    <x-status />
    @unless ($editable)
        <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Consultation seule : un administrateur peut modifier ces réglages.') }}</p>
    @endunless
    @error('season') <p role="alert" class="text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
    <div class="grid items-start gap-6 xl:grid-cols-[16rem_1fr]">
        <nav class="card flex flex-wrap gap-1 xl:flex-col" aria-label="{{ __('Sections des paramètres') }}">
            @foreach ($menu as $key => $label)
                <a href="{{ route('settings', $key) }}" @if ($section === $key) aria-current="page" @endif
                    class="rounded-xl px-4 py-2.5 font-medium xl:py-3 text-muted hover:bg-paper aria-[current]:bg-brand-soft aria-[current]:font-bold aria-[current]:text-brand-dark">{{ $label }}</a>
            @endforeach
        </nav>
        @if ($list)
            <div class="min-w-0 space-y-6">
            <form wire:submit="saveRows" class="card min-w-0">
                <h2 class="text-xl font-extrabold">{{ $list->label() }}</h2>
                <p class="mt-1 mb-5 text-sm text-muted">{{ __('Une ligne ne se supprime pas : désactivez-la pour ne plus la proposer.') }}</p>
                @if ($scale) <p class="-mt-3 mb-5 text-sm text-muted">{{ __('Points gagnés selon la place, et combien de mois ils comptent après la compétition. Un changement s’applique tout de suite au classement, y compris aux compétitions passées.') }}</p> @endif
                @error('rows') <p role="alert" class="mb-3 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                <fieldset @disabled(! $editable) class="table-box">
                    <table @class(['table-form', 'sm:[&_td]:px-1! sm:[&_th]:px-1!' => $scale])>
                        <thead class="eyebrow border-b border-line"><tr>
                            @foreach ($columns as $column) <th>{{ $labels[$column] }}</th> @endforeach
                            <th>{{ __('Active') }}</th><th><span class="sr-only">{{ __('Retirer') }}</span></th>
                        </tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $index => $row)
                                <tr wire:key="{{ $row['id'] ?? 'nouvelle-'.$index }}">
                                    @foreach ([...$columns, 'active'] as $column)
                                        @php($model = "rows.$index.$column")
                                        @php($aria = __(':value, ligne :value_2', ['value' => $labels[$column] ?? __('Active'), 'value_2' => $index + 1]))
                                        <td data-label="{{ $labels[$column] ?? __('Active') }}" @class(['max-sm:col-span-2' => $wide = $scale && $column === 'name'])>
                                            @if (in_array($column, ['ranked', 'is_over', 'active'], true))
                                                <input type="checkbox" wire:model="{{ $model }}" aria-label="{{ $aria }}" class="mt-3 ml-1 size-5 accent-brand">
                                            @elseif ($column === 'age_category_id')
                                                <select wire:model="{{ $model }}" aria-label="{{ $aria }}" class="input min-w-40">
                                                    <option value="">{{ __('Choisir…') }}</option>
                                                    @foreach ($ageCategories as $category) <option value="{{ $category->id }}">{{ __($category->name) }}</option> @endforeach
                                                </select>
                                            @elseif ($column === 'sex')
                                                <select wire:model="{{ $model }}" aria-label="{{ $aria }}" class="input min-w-32">
                                                    @foreach (App\Enums\Sex::cases() as $sex) <option value="{{ $sex->value }}">{{ $sex->label() }}</option> @endforeach
                                                </select>
                                            @else
                                                <input type="{{ in_array($column, ['min_age', 'max_age', 'limit_kg', 'points_1', 'points_2', 'points_3', 'points_5', 'points_7', 'valid_months'], true) ? 'number' : 'text' }}" wire:model="{{ $model }}" aria-label="{{ $aria }}" @class(['input', 'min-w-48 sm:px-2.5!' => $wide, 'min-w-24' => ! $scale, 'sm:w-15 sm:px-1! sm:text-center sm:[appearance:textfield]' => $scale && ! $wide])>
                                            @endif
                                            @error($model) <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                                        </td>
                                    @endforeach
                                    <td class="empty:hidden">
                                        @unless ($row['id'])
                                            <button type="button" wire:click="removeRow({{ $index }})" class="link mt-3 text-sm">{{ __('Retirer') }}</button>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </fieldset>
                @if ($editable)
                    <div class="mt-6 flex flex-wrap justify-between gap-3">
                        <button type="button" wire:click="addRow" class="btn btn-light"><x-icon name="plus" />{{ __('Ajouter une ligne') }}</button>
                        <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Enregistrer') }}</button>
                    </div>
                @endif
            </form>
            @if ($scale) @include('federation.competition-levels') @endif
            </div>
        @elseif ($section === App\Livewire\Federation\Settings::RULES)
            @include('federation.contest-rules')
        @else
            <div class="min-w-0 space-y-6">
                <section class="card">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <h2 class="text-xl font-extrabold">{{ __('Saisons') }}</h2>
                        @if ($editable && ! $seasons->contains(fn ($s) => $s->starts_on->isFuture()))
                            <button type="button" wire:click="prepareNextSeason" class="btn btn-light">{{ __('Préparer la saison suivante') }}</button>
                        @endif
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @forelse ($seasons as $season)
                            <button type="button" wire:key="{{ $season->id }}" wire:click="selectSeason('{{ $season->id }}')" aria-pressed="{{ $seasonId === $season->id ? 'true' : 'false' }}"
                                class="rounded-full border border-line px-4 py-2 text-sm font-semibold text-muted aria-pressed:border-brand/40 aria-pressed:bg-brand-soft aria-pressed:text-brand-dark">
                                {{ $season->name }}{{ $season->isCurrent() ? ' '.__('· en cours') : ($season->isOver() ? ' '.__('· terminée') : ' '.__('· à venir')) }}
                            </button>
                        @empty
                            <p class="text-muted">{{ __('Aucune saison. Chargez d\'abord les données de référence.') }}</p>
                        @endforelse
                    </div>
                    @if ($selected = $seasons->firstWhere('id', $seasonId))
                        <form wire:submit="saveSeason" class="mt-6">
                            <fieldset @disabled(! $editable || $selected->isOver()) class="flex flex-wrap items-start gap-4">
                                <x-field name="starts_on" :label="__('Début')" type="date" required />
                                <x-field name="ends_on" :label="__('Fin (les licences expirent)')" type="date" required />
                                @if ($editable && ! $selected->isOver()) <button class="btn btn-light mt-6.5">{{ __('Enregistrer les dates') }}</button> @endif
                            </fieldset>
                        </form>
                    @endif
                </section>
                @if ($selected)
                    <form wire:submit="saveFees" class="card">
                        <h2 class="mb-4 text-xl font-extrabold">{{ __('Tarifs :selected', ['selected' => $selected->name]) }}</h2>
                        <fieldset @disabled(! $editable || $selected->isOver()) class="table-box">
                            <table class="table-form">
                                <thead class="eyebrow border-b border-line"><tr><th>{{ __('Élément') }}</th><th>{{ __('Montant (FCFA)') }}</th><th>{{ __('Application') }}</th><th>{{ __('Actif') }}</th></tr></thead>
                                <tbody class="divide-y divide-line">
                                    @foreach (App\Enums\FeeType::cases() as $type)
                                        <tr wire:key="{{ $seasonId }}-{{ $type->value }}">
                                            <td class="cell-main font-bold">{{ $type->label() }}</td>
                                            <td data-label="{{ __('Montant (FCFA)') }}">
                                                <input type="number" min="0" wire:model="fees.{{ $type->value }}.amount" aria-label="{{ __('Montant, :type', ['type' => $type->label()]) }}" class="input w-40">
                                                @error("fees.{$type->value}.amount") <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                                            </td>
                                            <td class="cell-main text-sm text-muted">{{ $type->hint() }}</td>
                                            <td data-label="{{ __('Actif') }}"><input type="checkbox" wire:model="fees.{{ $type->value }}.active" aria-label="{{ __('Actif, :type', ['type' => $type->label()]) }}" class="size-5 accent-brand"></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </fieldset>
                        @if ($editable && ! $selected->isOver()) <button class="btn btn-primary mt-6">{{ __('Enregistrer les tarifs') }}</button> @endif
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>
