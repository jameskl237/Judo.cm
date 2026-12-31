<div class="max-w-4xl space-y-6">
    <x-page-header :title="__('Mes désignations')" :subtitle="__('Les événements à venir où la fédération compte sur vous')" />
    <ul class="card divide-y divide-line py-1!">
        @forelse ($designations as $designation)
            <li wire:key="{{ $designation->id }}" class="flex flex-wrap items-center gap-4 py-4">
                <x-event-date :date="$designation->event->starts_on" />
                <div class="min-w-48 flex-1"><p class="font-bold">{{ $designation->event->title }}</p>
                    <p class="text-sm text-muted">{{ $designation->event->dates }} · {{ $designation->event->place }}</p>
                    <p class="mt-1 text-sm font-semibold text-brand-dark">{{ $designation->position ?? $designation->duty()->translated() }}</p></div>
                <a href="{{ route('calendar.show', $designation->event) }}" class="btn btn-light">{{ __('Voir') }}</a>
                @if (App\Services\Events\DesignationService::hasWeighIn($designation)) <a href="{{ route('events.weigh-ins', $designation->event) }}" class="btn btn-primary">{{ __('Pesée') }}</a>
                    <a href="{{ route('events.contests', $designation->event) }}" class="btn btn-light">{{ __('Combats') }}</a> @endif
            </li>
        @empty
            <li class="py-8 text-center text-muted">{{ __('Aucune désignation à venir.') }}</li>
        @endforelse
    </ul>
</div>
