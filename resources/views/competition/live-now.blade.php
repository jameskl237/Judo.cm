<div class="space-y-8" wire:poll.15s>
    @assets @vite('resources/js/app.js') @endassets
    <x-page-header :title="__('Direct')" :subtitle="__('Les compétitions du jour, combat par combat')" />
    @forelse ($competitions as ['event' => $event, 'filmed' => $filmed, 'started' => $started, 'hasOrder' => $hasOrder, 'contests' => $contests])
        <section wire:key="{{ $event->id }}" class="space-y-4">
            <div class="card">
                <h2 class="text-xl font-extrabold">{{ $event->title }}</h2>
                <p class="mt-1 text-muted">{{ $event->dates }} · {{ $event->place }}</p>
                <p class="mt-4 flex flex-wrap gap-3">
                    @if ($filmed) <a href="{{ route('calendar.live', $event) }}" class="btn btn-primary"><x-icon name="video" />{{ __('Regarder le direct') }}</a> @endif
                    @if ($started) <a href="{{ route('calendar.results', $event) }}" @class(['btn', $filmed ? 'btn-light' : 'btn-primary'])><x-icon name="medal" />{{ __('Résultats en direct') }}</a> @endif
                    @if ($hasOrder) <a href="{{ route('calendar.order', $event) }}" class="btn btn-light"><x-icon name="clock" />{{ __('Ordre de passage') }}</a> @endif
                    <a href="{{ route('calendar.show', $event) }}" class="btn btn-light">{{ __('Voir la compétition') }}</a>
                </p>
            </div>
            @if ($contests->isNotEmpty())
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($contests as ['contest' => $contest, 'state' => $state]) <x-live-contest wire:key="live-{{ $contest->id }}-{{ $state['sequence'] }}" :$event :$contest :$state /> @endforeach
                </div>
            @else
                <p class="card text-muted">{{ __('Aucun combat appelé pour l’instant. Le score s’affichera ici tout seul.') }}</p>
            @endif
        </section>
    @empty
        <p class="card text-muted">{{ __('Aucune compétition aujourd’hui.') }}</p>
    @endforelse
    @foreach ([[__('Prochaines compétitions'), $next, 'calendar.show'], [__('Derniers résultats'), $recent, 'calendar.results']] as [$heading, $events, $target])
        @if ($events->isNotEmpty())
            <section><h2 class="mb-3 text-xl font-extrabold">{{ $heading }}</h2>
                <ul class="card divide-y divide-line py-1!">
                    @foreach ($events as $event)
                        <li><a href="{{ route($target, $event) }}" class="flex items-center gap-4 py-4 hover:opacity-75"><x-event-date :date="$event->starts_on" /><span class="min-w-0 flex-1"><span class="block font-bold">{{ $event->title }}</span><span class="block text-sm text-muted">{{ $event->place }} · {{ $event->region->name }}</span></span><x-icon name="chevron" class="text-muted" /></a></li>
                    @endforeach
                </ul></section>
        @endif
    @endforeach
</div>
