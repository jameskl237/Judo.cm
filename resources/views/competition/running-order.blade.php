<div wire:poll.15s class="space-y-6">
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ route('calendar.show', $event) }}" class="link">← {{ $event->title }}</a>
    <x-page-header :title="__('Ordre de passage')" :subtitle="$event->title.($shown ? ' · '.Carbon\CarbonImmutable::parse($shown)->isoFormat(__('dddd D MMMM')) : '')">
        @if ($tatamis) <a href="{{ route('screens.call', $event) }}" class="btn btn-light">{{ __('Écran d’appel') }}</a> @endif
    </x-page-header>
    @if ($tatamis === [])
        <p class="card text-muted">{{ __('L’ordre de passage n’est pas encore prêt. Il s’affichera ici dès que les combats seront répartis.') }}</p>
    @else
        <div>
            @if (count($days) > 1)
                <x-tabs action="showDay" :label="__('Choisir un jour')" :current="$shown" :options="collect($days)->mapWithKeys(fn ($date) => [$date => [Carbon\CarbonImmutable::parse($date)->isoFormat(__('ddd D MMM')), null]])->all()" />
            @endif
            <label for="club" class="mb-1.5 block text-sm font-semibold">{{ __('Suivre un club') }}</label>
            <select id="club" wire:model.live="club" class="input sm:w-auto"><option value="">{{ __('Tous les combats') }}</option>
                @foreach ($clubs as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                @if ($club !== '' && ! $clubs->has($club)) <option value="{{ $club }}">{{ __('Club sans combat à venir') }}</option> @endif
            </select>
            <p class="mt-2 text-sm text-muted">{{ $today ? __('Les heures suivent le retard ou l’avance de chaque tatami. La page se met à jour seule.') : __('Heures prévues.') }}</p>
        </div>
        @if ($mine !== null)
            <section class="card">
                <h2 class="text-lg font-extrabold">{{ __('Combats à venir · :value', ['value' => $clubs[$club] ?? __('ce club')]) }}</h2>
                <ol class="divide-y divide-line">
                    @forelse ($mine as $contest)
                        <x-passage wire:key="{{ $contest->id }}" :$contest :$club :before="$before[$contest->id] ?? null" :time="$expected[$contest->id] ?? null" tatami />
                    @empty
                        <li class="py-6 text-muted">{{ __('Aucun combat à venir pour ce club ce jour-là.') }}</li>
                    @endforelse
                </ol>
                <p class="border-t border-line pt-3 text-sm text-muted">{{ __('Un athlète encore qualifiable apparaît ici dès que son prochain combat est connu.') }}</p>
            </section>
        @else
            <div class="grid items-start gap-5 md:grid-cols-2">
                @foreach ($tatamis as $number => ['current' => $current, 'next' => $next])
                    <section wire:key="tatami-{{ $number }}" class="card">
                        <h2 class="text-lg font-extrabold">{{ __('Tatami :number', ['number' => $number]) }}</h2>
                        <ol class="divide-y divide-line">
                            @if ($current) <x-passage wire:key="{{ $current->id }}" :contest="$current" class="-mx-3 rounded-xl bg-brand-soft px-3" /> @endif
                            @foreach ($next as $contest) <x-passage wire:key="{{ $contest->id }}" :$contest :time="$expected[$contest->id]" /> @endforeach
                            @if ($next->isEmpty()) <li class="py-4 text-sm text-muted">{{ __('Plus de combat à venir sur ce tatami ce jour-là.') }}</li> @endif
                        </ol>
                    </section>
                @endforeach
            </div>
        @endif
    @endif
</div>
