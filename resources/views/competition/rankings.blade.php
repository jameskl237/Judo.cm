<div class="space-y-6">
    <x-page-header :title="match ($view) { 'clubs' => __('Classement des clubs'), 'regions' => __('Classement des régions'), default => $heading }" :subtitle="$view === 'athletes' ? ($category === '' ? __('Les points gagnés aux compétitions, toutes catégories confondues') : __('Les points gagnés aux compétitions, par catégorie')) : __('Les médailles gagnées aux compétitions de la saison')">
        @if (auth()->check() && ($view === 'athletes' ? $rows : $delegations)->isNotEmpty())
            <a href="{{ route('rankings.print', array_filter($view === 'athletes' ? ['sexe' => $sex, 'categorie' => $category] : ['vue' => $view, 'saison' => $season])) }}" target="_blank" class="btn btn-light"><x-icon name="download" />{{ __('Imprimer ou enregistrer en PDF') }}</a>
        @endif
    </x-page-header>
    <x-tabs action="show" :current="$view" :options="['athletes' => [__('Athlètes'), null], 'clubs' => [__('Clubs'), null], 'regions' => [__('Régions'), null]]" :label="__('Choisir un classement')" />
    @if ($view !== 'athletes')
        @include('competition.medal-table')
    @elseif ($categories->isEmpty())
        <p class="card text-muted">{{ __('Aucune catégorie n’est classée pour le moment.') }}</p>
    @else
        <x-tabs :current="$sex" :options="['' => [__('Tous'), null], 'F' => [__('Dames'), null], 'M' => [__('Hommes'), null]]" :label="__('Dames, hommes ou tous')" />
        <div class="max-w-md"><label for="category" class="mb-1.5 block text-sm font-semibold">{{ __('Catégorie') }}</label>
            <select id="category" wire:model.live="category" class="input">
                <option value="">{{ __('Toutes les catégories') }}</option>
                @foreach ($categories as $group => $options)
                    <optgroup label="{{ $group }}">@foreach ($options as $option) <option value="{{ $option->id }}">{{ $group }} {{ $option->label }}</option> @endforeach</optgroup>
                @endforeach
            </select></div>
        <section class="card" wire:key="{{ $sex }}-{{ $category }}">
            <ol class="divide-y divide-line">
                @forelse ($rows as $row)
                    <li wire:key="{{ $row['athlete']->id }}" class="py-3">
                        <div class="flex items-center gap-3">
                            <span class="w-8 shrink-0 text-center text-xl font-extrabold tabular-nums"><span class="sr-only">{{ __('Rang') }} </span>{{ $row['rank'] }}</span>
                            <x-athlete-photo :athlete="$row['athlete']" public />
                            <span class="min-w-0 flex-1 leading-tight"><a href="{{ route('judokas.show', $row['athlete']) }}" class="font-bold hover:underline">{{ $row['athlete']->full_name }}</a>
                                <span class="block text-sm text-muted">{{ $row['athlete']->club->name }} · {{ $row['athlete']->club->region->name }}</span></span>
                            <span class="shrink-0 text-right"><strong class="block text-xl leading-none font-extrabold tabular-nums">{{ $row['points'] }}</strong><span class="text-xs text-muted">{{ __('points') }}</span></span>
                        </div>
                        <details class="mt-1 pl-11 text-sm"><summary class="link inline-flex min-h-9 cursor-pointer items-center">{{ __('Détail des points') }}</summary>
                            <ul class="divide-y divide-line">
                                @foreach ($row['results'] as ['event' => $event, 'category' => $eventCategory, 'place' => $place, 'points' => $points])
                                    <li class="flex items-center gap-3 py-2"><x-place :$place /><span class="min-w-0 flex-1"><a href="{{ route('calendar.results', $event) }}" class="font-semibold hover:underline">{{ $event->title }}</a><span class="block text-muted">{{ $event->dates }}@if ($category === '') · {{ $eventCategory->label }}@endif</span></span><strong class="tabular-nums">+{{ $points }}</strong></li>
                                @endforeach
                            </ul></details>
                    </li>
                @empty
                    <li class="py-6 text-center text-muted">{{ $category === '' ? __('Aucun athlète n’a encore de points dans ce classement.') : __('Aucun athlète n’a encore de points dans cette catégorie.') }}</li>
                @endforelse
            </ol>
            @if ($remaining) <button type="button" wire:click="more" class="btn btn-light mt-4 w-full">{{ __('Afficher la suite') }}</button> @endif
        </section>
    @endif
</div>
