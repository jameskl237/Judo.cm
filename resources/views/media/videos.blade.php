<div class="space-y-6">
    <h1 class="text-3xl font-extrabold">{{ $judoka ? __('Vidéos de :name', ['name' => $judoka->full_name]) : __('Vidéos des combats') }}</h1>
    @if ($judoka) <p class="flex flex-wrap gap-x-5 gap-y-1"><a href="{{ route('judokas.show', $judoka) }}" class="link">{{ __('Sa fiche') }}</a><a href="{{ route('videos') }}" class="link">{{ __('Toutes les vidéos') }}</a></p> @endif
    <x-status />
    <x-filters :active="[$event, $category]">
        @unless ($judoka) <x-slot:search><input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Nom d’un judoka') }}" aria-label="{{ __('Rechercher un judoka') }}" class="input"></x-slot:search> @endunless
        <select wire:model.live="event" aria-label="{{ __('Compétition') }}" class="input"><option value="">{{ __('Toutes les compétitions') }}</option>
            @foreach ($events as $row) <option value="{{ $row->id }}">{{ $row->title }}</option> @endforeach</select>
        @if ($categories->isNotEmpty()) <select wire:model.live="category" aria-label="{{ __('Catégorie') }}" class="input"><option value="">{{ __('Toutes les catégories') }}</option>
            @foreach ($categories as $row) <option value="{{ $row->id }}">{{ $row->label }}</option> @endforeach</select> @endif
    </x-filters>
    @can('withdraw-videos') <x-checkbox name="withdrawn" wire:model.live="withdrawn">{{ __('Voir seulement les vidéos retirées') }}</x-checkbox> @endcan
    @if ($videos->isEmpty())
        <p class="card text-center text-muted">{{ $withdrawn && $events->isEmpty() ? __('Aucune vidéo retirée.') : ($events->isEmpty() ? __('Aucune vidéo pour le moment. Elles arrivent après chaque combat filmé.') : __('Aucune vidéo ne correspond.')) }}</p>
    @else
        <ul class="grid gap-4 md:grid-cols-2">
            @foreach ($videos as $video)
                @php($contest = $video->contest)
                <li wire:key="{{ $video->id }}" class="card relative hover:border-brand">
                    <p class="flex items-center justify-between gap-3"><a href="{{ route('videos.show', $video) }}" class="flex items-center gap-2 font-extrabold text-brand-dark after:absolute after:inset-0" aria-label="{{ __('Voir la vidéo : :white contre :blue', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name]) }}"><x-icon name="video" />{{ $contest->stage() }}</a><span class="text-sm font-semibold text-muted tabular-nums">{{ $video->duration }}</span></p>
                    <div class="mt-2"><x-contest-sides :$contest /></div>
                    <p class="mt-3 text-sm text-muted">{{ $contest->draw->event->title }} · {{ $contest->draw->category->label }} · {{ $video->starts_at->timezone('Africa/Douala')->format(__('d/m/Y')) }}</p>
                    @if ($video->withdrawn_at) <p class="mt-1 text-sm text-rose-ink">{{ __('Motif : :reason', ['reason' => $video->withdrawal_reason]) }}</p> @endif
                </li>
            @endforeach
        </ul>
        {{ $videos->links() }}
    @endif
</div>
