<div class="space-y-6">
    <x-page-header :title="__('Événements')" :subtitle="__('Compétitions, passages de DAN, séminaires et réunions')">
        <a href="{{ route('calendar') }}" class="btn btn-light">{{ __('Calendrier public') }}</a>
        @can('manage-events') <a href="{{ route('events.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouvel événement') }}</a> @endcan
    </x-page-header>
    <x-status />
    <section class="card">
        <div class="flex flex-wrap items-start justify-between gap-x-6">
            <x-tabs :current="$period" :options="['' => [__('À venir'), $counts['']], 'passes' => [__('Terminés'), $counts['passes']]]" :label="__('Filtrer par période')" />
            <x-filters class="mb-4 w-full sm:w-auto" :active="[$type, $region]">
                <select wire:model.live="type" aria-label="{{ __('Filtrer par type') }}" class="input"><option value="">{{ __('Tous les types') }}</option>
                    @foreach ($types as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="region" aria-label="{{ __('Filtrer par région') }}" class="input"><option value="">{{ __('Toutes les régions') }}</option>
                    @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                </select>
            </x-filters>
        </div>
        <ul class="divide-y divide-line">
            @forelse ($events as $event)
                <li wire:key="{{ $event->id }}">
                    <a href="{{ route('events.show', $event) }}" class="flex items-center gap-4 py-4 hover:opacity-75">
                        <x-event-date :date="$event->starts_on" />
                        <span class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1.5"><span class="min-w-0 flex-1 basis-52"><span class="block font-bold">{{ $event->title }}</span><span class="block text-sm text-muted">{{ $event->type->label() }} · {{ $event->place }}</span></span>
                        <span class="order-last text-sm text-muted md:order-none"><strong class="text-ink">{{ $event->active_entries_count }}</strong> {{ $event->active_entries_count > 1 ? __('engagés') : __('engagé') }}</span>
                        <x-event-status :$event /></span>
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
