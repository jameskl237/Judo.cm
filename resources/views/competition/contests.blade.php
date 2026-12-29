@php
    $hour = fn ($date) => $date->timezone('Africa/Douala')->format('H:i');
    $days = collect(range(0, (int) $event->starts_on->diffInDays($event->ends_on)))->map(fn ($n) => $event->starts_on->addDays($n));
    $queue = $tatamis->get((int) $tatami, collect());
    $movable = $open && $event->contests_planned_at;
@endphp
<div class="space-y-6">
    <x-page-header title="Combats" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ $federal ? route('events.show', $event) : route('designations') }}" class="btn btn-light">{{ $federal ? 'Retour à l’événement' : 'Mes désignations' }}</a>
        @if ($open && $total)
            <button type="button" wire:click="plan" @if ($planned->isNotEmpty()) wire:confirm="Refaire la répartition ? Les déplacements faits à la main seront perdus." @endif wire:loading.attr="disabled"
                @class(['btn', 'btn-primary' => ! $event->contests_planned_at, 'btn-light' => $event->contests_planned_at])>{{ $planned->isEmpty() ? 'Répartir les combats' : 'Refaire la répartition' }}</button>
        @endif
    </x-page-header>
    <x-status />
    <x-form-errors name="schedule" />
    @if (! $open) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">L’événement est annulé ou terminé : ses combats ne changent plus.</p>
    @elseif ($planned->isNotEmpty() && ! $event->contests_planned_at) <p class="rounded-xl bg-rose px-4 py-3 text-sm font-medium text-rose-ink">Un tirage, une date ou un réglage a changé. Refaites la répartition : cet ordre n’est plus à jour.</p> @endif
    @if ($missing->isNotEmpty()) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">Tirage pas encore publié : {{ $missing->pluck('label')->join(', ', ' et ') }}. Ces combats ne sont pas répartis.</p> @endif
    <div class="grid items-start gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <form wire:submit="save" class="card grid min-w-0 gap-4">
            <h2 class="text-lg font-extrabold">Réglages</h2>
            <fieldset class="grid gap-4" @disabled(! $open)>
                <div class="grid grid-cols-2 items-end gap-4">
                    @foreach (['tatamis' => 'Tatamis', 'referees' => 'Arbitres par combat', 'starts_at' => 'Premier combat', 'minutes' => 'Durée (min)', 'rest' => 'Repos minimal (min)', 'pause' => 'Entre deux combats (min)'] as $name => $label)
                        <div><label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
                            <input id="{{ $name }}" wire:model="settings.{{ $name }}" @if ($name === 'starts_at') type="time" @else inputmode="numeric" @endif class="input" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                            @error($name) <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
                    @endforeach
                </div>
                <p class="text-sm text-muted">Le repos compte entre deux combats d’un même athlète. Le temps entre deux combats couvre l’appel, le salut et un golden score.</p>
                @if ($categories->isNotEmpty())
                    <div><h3 class="text-sm font-semibold">Durée{{ $days->count() > 1 ? ' et jour' : '' }} par catégorie</h3><p class="mt-1 text-sm text-muted">Vide : la durée ci-dessus.</p>
                        <x-form-errors name="categories" />
                        <ul class="mt-2 divide-y divide-line">
                            @foreach ($categories as $category)
                                <li wire:key="{{ $category->id }}" class="py-2.5">
                                    <div class="flex flex-wrap items-center gap-2"><span class="min-w-32 flex-1 text-sm font-semibold">{{ $category->label }}</span>
                                        <input wire:model="rows.{{ $category->id }}.minutes" inputmode="numeric" placeholder="{{ $settings['minutes'] ?? '' }}" aria-label="Durée en minutes, {{ $category->label }}" class="input w-16! px-2! text-center">
                                        @if ($days->count() > 1) <select wire:model="rows.{{ $category->id }}.day" aria-label="Jour, {{ $category->label }}" class="input w-28! px-2!">@foreach ($days as $date) <option value="{{ $date->toDateString() }}">{{ $date->isoFormat('ddd D MMM') }}</option> @endforeach</select> @endif</div>
                                    @foreach (['minutes', 'day'] as $name) @error("categories.{$category->id}.{$name}") <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror @endforeach
                                </li>
                            @endforeach
                        </ul></div>
                @endif
                <button class="btn btn-light" wire:loading.attr="disabled">Enregistrer les réglages</button>
            </fieldset>
        </form>
        <section class="card min-w-0">
            <h2 class="mb-4 text-lg font-extrabold">Ordre des combats</h2>
            @if ($planned->isEmpty())
                <p class="py-8 text-center text-muted">{{ $total ? $total.($total > 1 ? ' combats à répartir. Vérifiez les réglages, puis répartissez-les.' : ' combat à répartir.') : 'Aucun combat : la fédération doit d’abord publier les tirages.' }}</p>
            @else
                @if ($planned->count() > 1)
                    <x-tabs action="showDay" label="Choisir un jour" :current="$current" :options="$planned->map(fn ($rows, $date) => [Carbon\CarbonImmutable::parse($date)->isoFormat('dddd D MMMM'), $rows->count()])->all()" />
                @endif
                <x-tabs action="showTatami" label="Choisir un tatami" :current="$tatami" :options="$tatamis->map(fn ($rows, $number) => ['Tatami '.$number, $rows->count()])->all()" />
                @if ($queue->isNotEmpty()) <p class="mb-2 text-sm text-muted">De {{ $hour($queue->first()->planned_at) }} à {{ $hour($ends[$queue->last()->id]) }} environ. Fin de la journée vers {{ $hour($tatamis->flatten()->map(fn ($contest) => $ends[$contest->id])->max()) }}.</p> @endif
                <ol class="divide-y divide-line">
                    @forelse ($queue as $contest)
                        @php($name = "combat {$contest->number}, {$contest->draw->category->label}")
                        <li wire:key="{{ $contest->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                            <p class="w-14 shrink-0"><strong class="block text-lg leading-tight tabular-nums">{{ $hour($contest->planned_at) }}</strong><span class="text-xs text-muted">n° {{ $contest->running_order }}</span></p>
                            <div class="min-w-52 flex-1">
                                <p class="text-sm text-muted"><strong class="text-ink">{{ $contest->draw->category->label }}</strong> · {{ $contest->label() }} · combat {{ $contest->number }}</p>
                                @foreach ([['Blanc', $contest->white, $contest->white_from, 'bg-white'], ['Bleu', $contest->blue, $contest->blue_from, 'bg-blue-800']] as [$color, $entry, $from, $class])
                                    <p class="mt-1 flex items-center gap-2 text-sm"><i class="size-3 shrink-0 rounded-sm border border-muted/60 {{ $class }}"></i><span class="sr-only">{{ $color }} : </span>
                                        @if ($entry) <span><span class="font-semibold">{{ $entry->person_name }}</span> <span class="text-muted">{{ $entry->club->name }}</span></span> @else <span class="text-muted">{{ App\Models\Contest::sourceLabel($from) }}</span> @endif</p>
                                @endforeach
                            </div>
                            @if ($movable)
                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="move('{{ $contest->id }}', 'up')" wire:loading.attr="disabled" @disabled($loop->first) aria-label="Avancer le {{ $name }}" class="btn btn-light px-3! py-2!">↑</button>
                                    <button type="button" wire:click="move('{{ $contest->id }}', 'down')" wire:loading.attr="disabled" @disabled($loop->last) aria-label="Reculer le {{ $name }}" class="btn btn-light px-3! py-2!">↓</button>
                                    @if ($count > 1)
                                        <select x-on:change="$wire.move('{{ $contest->id }}', $event.target.value); $event.target.value = ''" aria-label="Changer de tatami le {{ $name }}" class="input w-28! px-2! py-2!"><option value="">Déplacer</option>
                                            @foreach (range(1, $count) as $number) @if ($number !== $contest->tatami) <option value="{{ $number }}">Tatami {{ $number }}</option> @endif @endforeach</select>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="py-6 text-center text-muted">Aucun combat sur ce tatami.</li>
                    @endforelse
                </ol>
            @endif
        </section>
    </div>
</div>
