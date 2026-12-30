@php
    $hour = fn ($date) => $date->timezone('Africa/Douala')->format('H:i');
    $days = collect(range(0, (int) $event->starts_on->diffInDays($event->ends_on)))->map(fn ($n) => $event->starts_on->addDays($n));
    $queue = $tatamis->get((int) $tatami, collect());
    $movable = $open && $event->contests_planned_at;
@endphp
<div class="space-y-6">
    <x-page-header :title="__('Combats')" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ $federal ? route('events.show', $event) : route('designations') }}" class="btn btn-light">{{ $federal ? __('Retour à l’événement') : __('Mes désignations') }}</a>
        @if ($visible) <a href="{{ route('calendar.order', $event) }}" target="_blank" class="btn btn-light">{{ __('Page des coachs') }}</a><a href="{{ route('screens.call', $event) }}" target="_blank" class="btn btn-light">{{ __('Écran d’appel') }}</a> @endif
        @can('broadcast', $event) <a href="{{ route('events.streams', $event) }}" class="btn btn-light"><x-icon name="video" />{{ __('Direct vidéo') }}</a> @endcan
        @if ($started) <a href="{{ route('calendar.results', $event) }}" target="_blank" class="btn btn-light">{{ __('Résultats') }}</a>@if ($federal && $total) <a href="{{ route('events.results.print', $event) }}" target="_blank" class="btn btn-light">{{ __('Palmarès (PDF)') }}</a> @endif @endif
        @if ($open && $total)
            <button type="button" wire:click="plan" @if ($planned->isNotEmpty()) wire:confirm="{{ $started ? __('Refaire la répartition ? Une journée commencée garde son ordre ; les autres perdent leurs déplacements et leurs arbitres.') : __('Refaire la répartition ? Les déplacements et les arbitres déjà choisis seront perdus.') }}" @endif wire:loading.attr="disabled"
                @class(['btn', 'btn-primary' => ! $event->contests_planned_at, 'btn-light' => $event->contests_planned_at])>{{ $planned->isEmpty() ? __('Répartir les combats') : __('Refaire la répartition') }}</button>
        @endif
    </x-page-header>
    <x-status />
    <x-form-errors name="schedule" />
    <x-form-errors name="referees" />
    @if (! $open) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('L’événement est annulé ou terminé : ses combats ne changent plus.') }}</p>
    @elseif ($planned->isNotEmpty() && ! $event->contests_planned_at) <p class="rounded-xl bg-rose px-4 py-3 text-sm font-medium text-rose-ink">{{ __('Un tirage, une date ou un réglage a changé. Refaites la répartition : cet ordre n’est plus à jour.') }}</p> @endif
    @if ($missing->isNotEmpty()) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Tirage pas encore publié : :join. Ces combats ne sont pas répartis.', ['join' => $missing->pluck('label')->join(', ', ' et ')]) }}</p> @endif
    <div class="grid items-start gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
        <form wire:submit="save" class="card grid min-w-0 gap-4">
            <h2 class="text-lg font-extrabold">{{ __('Réglages') }}</h2>
            <fieldset class="grid gap-4" @disabled(! $open)>
                <div class="grid grid-cols-2 items-end gap-4">
                    @foreach (['tatamis' => __('Tatamis'), 'referees' => __('Arbitres par combat'), 'starts_at' => __('Premier combat'), 'minutes' => __('Durée (min)'), 'rest' => __('Repos minimal (min)'), 'pause' => __('Entre deux combats (min)')] as $name => $label)
                        <div><label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
                            <input id="{{ $name }}" wire:model="settings.{{ $name }}" @if ($name === 'starts_at') type="time" @else inputmode="numeric" @endif class="input" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                            @error($name) <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
                    @endforeach
                </div>
                <p class="text-sm text-muted">{{ __('Le repos compte entre deux combats d’un même athlète. Le temps entre deux combats couvre l’appel, le salut et un golden score.') }}</p>
                @if ($categories->isNotEmpty())
                    <div><h3 class="text-sm font-semibold">{{ __('Durée:choice par catégorie', ['choice' => $days->count() > 1 ? ' '.__('et jour') : '']) }}</h3><p class="mt-1 text-sm text-muted">{{ __('Vide : la durée affichée en gris, celle de la catégorie d’âge ou, sans règle, la durée ci-dessus.') }}</p>
                        <x-form-errors name="categories" />
                        <ul class="mt-2 divide-y divide-line">
                            @foreach ($categories as $category)
                                <li wire:key="{{ $category->id }}" class="py-2.5">
                                    <div class="flex flex-wrap items-center gap-2"><span class="min-w-32 flex-1 text-sm font-semibold">{{ $category->label }}</span>
                                        <input wire:model="rows.{{ $category->id }}.minutes" inputmode="numeric" placeholder="{{ $usual($category) }}" aria-label="{{ __('Durée en minutes, :category', ['category' => $category->label]) }}" class="input w-16! px-2! text-center">
                                        @if ($days->count() > 1) <select wire:model="rows.{{ $category->id }}.day" aria-label="{{ __('Jour, :category', ['category' => $category->label]) }}" class="input w-28! px-2!">@foreach ($days as $date) <option value="{{ $date->toDateString() }}">{{ $date->isoFormat(__('ddd D MMM')) }}</option> @endforeach</select> @endif</div>
                                    @foreach (['minutes', 'day'] as $name) @error("categories.{$category->id}.{$name}") <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror @endforeach
                                </li>
                            @endforeach
                        </ul></div>
                @endif
                <button class="btn btn-light" wire:loading.attr="disabled">{{ __('Enregistrer les réglages') }}</button>
            </fieldset>
        </form>
        <section class="card">
            <h2 class="text-lg font-extrabold">{{ __('Arbitres · :count', ['count' => $referees['people']->count()]) }}</h2>
            @if ($planned->isNotEmpty() && $referees['people']->isNotEmpty())
                <p class="mt-1 text-sm text-muted">{{ $incomplete ? __(':incomplete:choice encore un arbitre.', ['incomplete' => $incomplete, 'choice' => $incomplete > 1 ? ' '.__('combats attendent') : ' '.__('combat attend')]) : __('Tous les combats ont leurs arbitres.') }}</p>
                @if ($referees['problems']) <p class="mt-3 rounded-xl bg-rose px-4 py-3 text-sm font-medium text-rose-ink">{{ __(':count :choice à remplacer, signalé en rouge dans la liste.', ['count' => count($referees['problems']), 'choice' => count($referees['problems']) > 1 ? __('combats ont un arbitre') : __('combat a un arbitre')]) }}</p> @endif
            @endif
            @if ($movable && $referees['people']->isNotEmpty())
                <div class="mt-4 grid gap-3">
                    @if ($incomplete || $referees['problems']) <button type="button" wire:click="completeReferees" wire:loading.attr="disabled" class="btn btn-primary">{{ $referees['loads'] ? __('Compléter et corriger') : __('Affecter les arbitres') }}</button> @endif
                    @if ($referees['loads']) <button type="button" wire:click="completeReferees(true)" wire:confirm="{{ __('Refaire toute l’affectation ? Les choix faits à la main seront perdus.') }}" wire:loading.attr="disabled" class="btn btn-light">{{ __('Tout réaffecter') }}</button> @endif
                </div>
            @endif
            <ul class="mt-3 divide-y divide-line">
                @forelse ($referees['people'] as $person)
                    <li wire:key="ref-{{ $person->id }}" class="flex items-start justify-between gap-3 py-2.5 text-sm">
                        <span class="min-w-0"><span class="block font-semibold">{{ $person->full_name }}</span>
                            <span @class(['text-muted' => $referees['clubs'][$person->id], 'font-medium text-warm-ink' => ! $referees['clubs'][$person->id]])>{{ implode(', ', $referees['clubs'][$person->id]) ?: __('Club inconnu : à vérifier par vous') }}</span></span>
                        <span class="shrink-0 text-muted">{{ $referees['loads'][$person->id] ?? 0 }} {{ ($referees['loads'][$person->id] ?? 0) > 1 ? __('combats') : __('combat') }}</span></li>
                @empty
                    <li class="py-2 text-sm text-muted">{{ __('Aucun arbitre désigné. Le président les choisit dans les désignations de l’événement.') }}</li>
                @endforelse
            </ul>
        </section>
        </div>
        <section class="card min-w-0">
            <h2 class="mb-4 text-lg font-extrabold">{{ __('Ordre des combats') }}</h2>
            @if ($planned->isEmpty())
                <p class="py-8 text-center text-muted">{{ $total ? $total.($total > 1 ? ' '.__('combats à répartir. Vérifiez les réglages, puis répartissez-les.') : ' '.__('combat à répartir.')) : __('Aucun combat : la fédération doit d’abord publier les tirages.') }}</p>
            @else
                @if ($planned->count() > 1)
                    <x-tabs action="showDay" :label="__('Choisir un jour')" :current="$current" :options="$planned->map(fn ($rows, $date) => [Carbon\CarbonImmutable::parse($date)->isoFormat(__('dddd D MMMM')), $rows->count()])->all()" />
                @endif
                <x-tabs action="showTatami" :label="__('Choisir un tatami')" :current="$tatami" :options="$tatamis->map(fn ($rows, $number) => [__('Tatami :number', ['number' => $number]), $rows->count()])->all()" />
                @if ($queue->isNotEmpty()) <p class="mb-2 text-sm text-muted">{{ __('De :hour à :hour_2 environ. Fin de la journée vers :hour_3.', ['hour' => $hour($queue->first()->planned_at), 'hour_2' => $hour($ends[$queue->last()->id]), 'hour_3' => $hour($tatamis->flatten()->map(fn ($contest) => $ends[$contest->id])->max())]) }}</p> @endif
                @php($current = $queue->firstWhere('state', App\Enums\ContestState::InProgress) ?? $queue->whereNotNull('called_at')->last())
                @php($upcoming = $queue->first(fn ($contest) => $contest->isWaiting()))
                @if ($open && $queue->isNotEmpty())
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-brand-soft p-4">
                        <p class="text-sm">@if ($current) {{ __('En cours :') }} <strong>{{ __('Combat :number', ['number' => $current->number]) }} · {{ $current->draw->category->label }}</strong> @else <strong>{{ __('Aucun combat appelé') }}</strong> @endif<br>
                            {{ $upcoming ? __('Prochain : combat :number · :category', ['number' => $upcoming->number, 'category' => $upcoming->draw->category->label]) : __('Tous les combats de ce tatami sont appelés.') }}{{ $upcoming && ! $callable ? __(', à appeler le jour prévu.') : '' }}</p>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('desk', [$event, $tatami]) }}" class="btn btn-light">{{ __('Pupitre') }}</a>
                            <a href="{{ route('scoreboard', [$event, $tatami]) }}" target="_blank" class="btn btn-light">{{ __('Tableau pour la télé') }}</a>
                            @if ($current?->state === App\Enums\ContestState::Pending) <button type="button" wire:click="cancelCall('{{ $current->id }}')" wire:confirm="{{ __('Annuler l’appel du combat :number ?', ['number' => $current->number]) }}" wire:loading.attr="disabled" class="btn btn-light">{{ __('Annuler l’appel') }}</button> @endif
                            @if ($upcoming && $callable) <button type="button" wire:click="callContest('{{ $upcoming->id }}')" wire:loading.attr="disabled" class="btn btn-primary"><x-icon name="megaphone" />{{ __('Appeler le combat :number', ['number' => $upcoming->number]) }}</button> @endif
                        </div>
                    </div>
                @endif
                <ol class="divide-y divide-line">
                    @forelse ($queue as $contest)
                        @php($name = __('combat :number, :category', ['number' => $contest->number, 'category' => $contest->draw->category->label]))
                        <li wire:key="{{ $contest->id }}" @class(['flex flex-wrap items-center gap-x-4 gap-y-2 py-3', 'opacity-55' => $contest->called_at && ! $contest->is($current)])>
                            <p class="w-14 shrink-0"><strong class="block text-lg leading-tight tabular-nums">{{ $hour($contest->planned_at) }}</strong><span class="text-xs text-muted">n° {{ $contest->running_order }}</span></p>
                            <div class="min-w-52 flex-1">
                                <p class="text-sm text-muted"><strong class="text-ink">{{ $contest->draw->category->label }}</strong> {{ __('· :contest · combat :number', ['contest' => $contest->label(), 'number' => $contest->number]) }}@if ($contest->called_at || $contest->finished_at) <x-badge :tone="$contest->is($current) ? 'green' : 'gray'" class="ml-1">{{ $contest->state === App\Enums\ContestState::Finished ? __('Terminé') : ($contest->is($current) ? __('En cours') : __('Appelé')) }} · {{ $hour($contest->finished_at ?? $contest->called_at) }}</x-badge>@endif</p>
                                @foreach ([[__('Blanc'), $contest->white, $contest->white_from, 'bg-white'], [__('Bleu'), $contest->blue, $contest->blue_from, 'bg-blue-800']] as [$color, $entry, $from, $class])
                                    <p class="mt-1 flex items-center gap-2 text-sm"><i class="size-3 shrink-0 rounded-sm border border-muted/60 {{ $class }}"></i><span class="sr-only">{{ $color }} : </span>
                                        @if ($entry) <span><span class="font-semibold">{{ $entry->person_name }}</span> <span class="text-muted">{{ $entry->club->name }}</span></span> @else <span class="text-muted">{{ App\Models\Contest::sourceLabel($from) }}</span> @endif</p>
                                @endforeach
                                @if ($contest->win_reason) <p class="mt-1.5 text-sm font-semibold">{{ $contest->winner_entry_id ? __('Vainqueur : :person_name', ['person_name' => $contest->{$contest->winner_entry_id === $contest->white_entry_id ? 'white' : 'blue'}->person_name]) : __('Aucun vainqueur') }} · {{ $contest->win_reason->label() }}</p> @endif
                                @if ($contest->referees->isNotEmpty()) <p class="mt-1.5 text-sm text-muted">{{ $contest->referees->count() > 1 ? __('Arbitres') : __('Arbitre') }} : {{ $contest->referees->pluck('user.full_name')->join(', ') }}</p> @endif
                                @foreach ($referees['problems'][$contest->id] ?? [] as $problem) <p class="mt-1 text-sm font-medium text-flag-red">{{ $problem }}</p> @endforeach
                            </div>
                            @if ($open && $contest->state === App\Enums\ContestState::Finished && $contest->actions_exists)
                                <button type="button" wire:click="askReopen('{{ $contest->id }}')" aria-expanded="{{ $reopening === $contest->id ? 'true' : 'false' }}" aria-label="{{ __('Corriger le résultat du :name', ['name' => $name]) }}" class="btn btn-light px-3! py-2! text-sm!">{{ __('Corriger le résultat') }}</button>
                                @if ($reopening === $contest->id)
                                    <form wire:submit="reopen" class="grid w-full gap-3 rounded-xl bg-paper p-4">
                                        <p class="text-sm text-muted">{{ __('Le combat redevient modifiable. Les combattants placés dans la suite du tirage en sortent, jusqu’à la nouvelle validation.') }}</p>
                                        <x-field name="reason" :label="__('Motif, gardé dans l’historique')" maxlength="150" required />
                                        <x-form-errors name="action" />
                                        <button class="btn btn-primary justify-self-start" wire:loading.attr="disabled">{{ __('Rouvrir et aller au pupitre') }}</button>
                                    </form>
                                @endif
                            @endif
                            @if ($movable)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($referees['people']->isNotEmpty()) <button type="button" wire:click="askReferees('{{ $contest->id }}')" aria-expanded="{{ $refereeing === $contest->id ? 'true' : 'false' }}" aria-label="{{ __('Choisir les arbitres du :name', ['name' => $name]) }}" class="btn btn-light px-3! py-2! text-sm!">{{ __('Arbitres') }}</button> @endif
                                    @if ($contest->isWaiting())
                                    <button type="button" wire:click="move('{{ $contest->id }}', 'up')" wire:loading.attr="disabled" @disabled($loop->first || $contest->is($upcoming)) aria-label="{{ __('Avancer le :name', ['name' => $name]) }}" class="btn btn-light px-3! py-2!">↑</button>
                                    <button type="button" wire:click="move('{{ $contest->id }}', 'down')" wire:loading.attr="disabled" @disabled($loop->last) aria-label="{{ __('Reculer le :name', ['name' => $name]) }}" class="btn btn-light px-3! py-2!">↓</button>
                                    @if ($count > 1)
                                        <select x-on:change="$wire.move('{{ $contest->id }}', $event.target.value); $event.target.value = ''" aria-label="{{ __('Changer de tatami le :name', ['name' => $name]) }}" class="input w-28! px-2! py-2!"><option value="">{{ __('Déplacer') }}</option>
                                            @foreach (range(1, $count) as $number) @if ($number !== $contest->tatami) <option value="{{ $number }}">{{ __('Tatami :number', ['number' => $number]) }}</option> @endif @endforeach</select>
                                    @endif
                                    @endif
                                </div>
                                @if ($refereeing === $contest->id)
                                    <div class="grid w-full gap-3 rounded-xl bg-paper p-4 sm:grid-cols-3">
                                        @foreach (range(1, $perContest) as $position)
                                            @php($holder = $contest->referees->firstWhere('position', $position)?->user_id)
                                            <div wire:key="place-{{ $contest->id }}-{{ $position }}-{{ $holder }}"><label for="place-{{ $position }}" class="mb-1.5 block text-sm font-semibold">{{ App\Models\ContestReferee::role($position) }}</label>
                                                <select id="place-{{ $position }}" x-on:change="$wire.assign({{ $position }}, $event.target.value)" class="input"><option value="">{{ __('Non attribué') }}</option>
                                                    @if ($holder && ! $referees['people']->has($holder)) <option selected disabled>{{ __(':full_name · plus désigné', ['full_name' => $contest->referees->firstWhere('position', $position)->user->full_name]) }}</option> @endif
                                                    @foreach ($referees['people'] as $person)
                                                        @php($reason = match ($referees['obstacles'][$contest->id][$person->id] ?? null) { 'club' => __('même club'), 'busy' => __('occupé'), default => $holder !== $person->id && $contest->referees->contains('user_id', $person->id) ? __('déjà sur ce combat') : null })
                                                        <option value="{{ $person->id }}" @selected($holder === $person->id) @disabled($reason)>{{ $person->full_name }}{{ $reason ? " · {$reason}" : '' }}</option>
                                                    @endforeach</select></div>
                                        @endforeach
                                    </div>
                                @endif
                            @endif
                        </li>
                    @empty
                        <li class="py-6 text-center text-muted">{{ __('Aucun combat sur ce tatami.') }}</li>
                    @endforelse
                </ol>
            @endif
        </section>
    </div>
</div>
