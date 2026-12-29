<div class="space-y-6">
    <h1 class="text-3xl font-extrabold">{{ __('Calendrier') }}</h1>
    <div class="flex flex-wrap gap-3">
        <select wire:model.live="type" aria-label="{{ __('Filtrer par type') }}" class="input w-auto"><option value="">{{ __('Tous les types') }}</option>
            @foreach ($types as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
        </select>
        <select wire:model.live="region" aria-label="{{ __('Filtrer par région') }}" class="input w-auto"><option value="">{{ __('Toutes les régions') }}</option>
            @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
        </select>
        <select wire:model.live="category" aria-label="{{ __('Filtrer par catégorie') }}" class="input w-auto"><option value="">{{ __('Toutes les catégories') }}</option>
            @foreach ($categories as $value => $option) <option value="{{ $value }}">{{ $option }}</option> @endforeach
        </select>
    </div>
    <x-tabs :current="$period" :options="['' => [__('À venir'), null], 'passes' => [__('Terminés'), null]]" :label="__('Filtrer par période')" />
    @forelse ($events->groupBy(fn ($event) => $event->starts_on->isoFormat(__('MMMM YYYY'))) as $month => $group)
        <section wire:key="{{ $month }}"><h2 class="eyebrow mb-2">{{ $month }}</h2>
            <ul class="card divide-y divide-line py-1!">
                @foreach ($group as $event)
                    <li wire:key="{{ $event->id }}"><a href="{{ route('calendar.show', $event) }}" class="flex items-center gap-4 py-4 hover:opacity-75">
                        <x-event-date :date="$event->starts_on" />
                        <span class="min-w-0 flex-1"><span class="block font-bold break-words">{{ $event->title }}</span><span class="block text-sm text-muted">{{ $event->type->label() }} · {{ $event->place }} · {{ $event->region->name }}</span><x-event-status :$event class="mt-1.5" /></span>
                        <x-icon name="chevron" class="text-muted" /></a></li>
                @endforeach
            </ul></section>
    @empty
        <p class="card text-center text-muted">{{ __('Aucun événement ne correspond.') }}</p>
    @endforelse
    {{ $events->links() }}
</div>
