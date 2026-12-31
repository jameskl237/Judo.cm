<div>
    <div class="fil" role="group" aria-label="{{ __('Filtrer par type') }}">
        <button type="button" wire:click="$set('type', '')" aria-pressed="{{ $type === '' ? 'true' : 'false' }}">{{ __('Tous') }}</button>
        @foreach ($types as $option) <button type="button" wire:key="{{ $option->value }}" wire:click="$set('type', '{{ $option->value }}')" aria-pressed="{{ $type === $option->value ? 'true' : 'false' }}">{{ $option->label() }}</button> @endforeach
    </div>
    <div id="ev" aria-live="polite">
        @forelse ($events as $event)
            @php([$open, $label] = match (true) {
                $event->status === App\Enums\EventStatus::Cancelled => [false, __('Annulé')],
                $event->starts_on->toDateString() <= App\Models\Event::today() => [true, __('En cours')],
                $event->acceptsEntries() => [true, __('Engagements ouverts')],
                default => [false, __('Bientôt')],
            })
            <article wire:key="{{ $event->id }}"><time datetime="{{ $event->starts_on->toDateString() }}"><b>{{ $event->starts_on->format('d') }}</b>{{ $event->starts_on->isoFormat('MMMM') }}</time><h3><a href="{{ route('calendar.show', $event) }}">{{ $event->title }}</a></h3><p>{{ $event->place }}</p><span class="st {{ $open ? '' : 'non' }}">{{ $label }}</span></article>
        @empty
            <p class="rien">{{ __('Aucun événement à venir pour le moment.') }}</p>
        @endforelse
    </div>
    <p class="plus"><a class="btn" href="{{ route('calendar') }}">{{ __('Voir tout le calendrier') }}</a></p>
</div>
