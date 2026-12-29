<div class="space-y-6">
    <x-page-header :title="__('Événements')" :subtitle="__('Compétitions, passages de DAN, séminaires et réunions')">
        <a href="{{ route('calendar') }}" class="btn btn-light">{{ __('Calendrier public') }}</a>
        @can('manage-events') <a href="{{ route('events.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouvel événement') }}</a> @endcan
    </x-page-header>
    <x-status />
    <section class="card">
        <div class="flex flex-wrap items-start justify-between gap-x-6">
            <x-tabs :current="$period" :options="['' => [__('À venir'), $counts['']], 'passes' => [__('Terminés'), $counts['passes']]]" :label="__('Filtrer par période')" />
            <div class="mb-4 flex flex-wrap gap-3">
                <select wire:model.live="type" aria-label="{{ __('Filtrer par type') }}" class="input w-auto"><option value="">{{ __('Tous les types') }}</option>
                    @foreach ($types as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="region" aria-label="{{ __('Filtrer par région') }}" class="input w-auto"><option value="">{{ __('Toutes les régions') }}</option>
                    @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                </select>
            </div>
        </div>
        <ul class="divide-y divide-line">
            @forelse ($events as $event)
                <li wire:key="{{ $event->id }}">
                    <a href="{{ route('events.show', $event) }}" class="flex items-center gap-4 py-4 hover:opacity-75">
                        <x-event-date :date="$event->starts_on" />
                        <span class="min-w-0 flex-1"><span class="block font-bold break-words">{{ $event->title }}</span><span class="block text-sm text-muted">{{ $event->type->label() }} · {{ $event->place }}</span>
                            <x-event-status :$event class="mt-1.5 sm:hidden" /></span>
                        <span class="hidden text-sm text-muted md:block"><strong class="text-ink">{{ $event->active_entries_count }}</strong> {{ $event->active_entries_count > 1 ? __('engagés') : __('engagé') }}</span>
                        <x-event-status :$event class="hidden sm:inline-flex" />
                        <x-icon name="chevron" class="text-muted" />
                    </a>
                </li>
            @empty
                <li class="py-8 text-center text-muted">{{ __('Aucun événement.') }}</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $events->links() }}</div>
    </section>
</div>
