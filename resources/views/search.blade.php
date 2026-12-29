<div class="space-y-6">
    <h1 class="text-3xl font-extrabold">{{ __('Rechercher') }}</h1>
    <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Un athlète, un club, une compétition…') }}" aria-label="{{ __('Rechercher un athlète, un club ou un événement') }}" class="input" autofocus>
    @if (! $ready)
        <p class="text-muted">{{ __('Tapez au moins deux lettres. Vous pouvez aussi voir') }} <a href="{{ route('judokas') }}" class="link">{{ __('tous les judokas') }}</a> {{ __('ou') }} <a href="{{ route('calendar') }}" class="link">{{ __('le calendrier') }}</a>.</p>
    @elseif ($athletes->isEmpty() && $clubs->isEmpty() && $events->isEmpty())
        <p class="card text-center text-muted">{{ __('Aucun résultat.') }}</p>
    @endif
    @if ($athletes->isNotEmpty())
        <section><div class="mb-2 flex justify-between"><h2 class="eyebrow">{{ __('Athlètes') }}</h2><a href="{{ route('judokas', ['q' => $search]) }}" class="link text-sm">{{ __('Tout voir') }}</a></div>
            <ul class="card divide-y divide-line py-1!">@foreach ($athletes as $athlete)
                <li><a href="{{ route('judokas.show', $athlete) }}" class="flex items-center gap-4 py-3 hover:opacity-75"><x-athlete-photo :$athlete public /><span><span class="block font-bold">{{ $athlete->full_name }}</span><span class="block text-sm text-muted">{{ $athlete->club->name }} · {{ __($athlete->grade->name) }}</span></span></a></li>
            @endforeach</ul></section>
    @endif
    @if ($clubs->isNotEmpty())
        <section><h2 class="eyebrow mb-2">{{ __('Clubs') }}</h2>
            <ul class="card divide-y divide-line py-1!">@foreach ($clubs as $club)
                <li><a href="{{ route('judokas', ['club' => $club->id]) }}" class="flex items-center gap-4 py-3 hover:opacity-75"><x-club-badge :$club /><span><span class="block font-bold">{{ $club->name }}</span><span class="block text-sm text-muted">{{ $club->city }} · {{ $club->region->name }}</span></span></a></li>
            @endforeach</ul></section>
    @endif
    @if ($events->isNotEmpty())
        <section><h2 class="eyebrow mb-2">{{ __('Compétitions et événements') }}</h2>
            <ul class="card divide-y divide-line py-1!">@foreach ($events as $event)
                <li><a href="{{ route('calendar.show', $event) }}" class="flex items-center gap-4 py-3 hover:opacity-75"><x-event-date :date="$event->starts_on" /><span class="min-w-0 flex-1"><span class="block font-bold">{{ $event->title }}</span><span class="block text-sm text-muted">{{ $event->type->label() }} · {{ $event->dates }} · {{ $event->city }}</span></span></a></li>
            @endforeach</ul></section>
    @endif
</div>
