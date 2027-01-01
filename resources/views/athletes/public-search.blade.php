<div class="space-y-6">
    <h1 class="text-3xl font-extrabold">{{ __('Judokas:choice', ['choice' => $clubName ? ' · '.$clubName : '']) }}</h1>
    @if ($clubName) <a href="{{ route('judokas') }}" class="link">{{ __('Voir tous les judokas') }}</a> @endif
    <x-search :placeholder="__('Nom, prénom…')" :label="__('Rechercher un judoka')" :$suggestions />
    @if ($followedCount || $followed)
        <div class="flex flex-wrap gap-3">@foreach ([[false, __('Tous les judokas')], [true, __('Ceux que je suis (:count)', ['count' => $followedCount])]] as [$value, $label])
            <button type="button" wire:click="filter({{ $value ? 'true' : 'false' }})" aria-pressed="{{ $followed === $value ? 'true' : 'false' }}" @class(['btn', $followed === $value ? 'btn-primary' : 'btn-light'])>{{ $label }}</button>
        @endforeach</div>
    @endif
    <ul class="card divide-y divide-line">
        @forelse ($athletes as $athlete)
            <li wire:key="{{ $athlete->id }}">
                <a href="{{ route('judokas.show', $athlete) }}" class="flex items-center gap-4 py-4 hover:underline">
                    <x-athlete-photo :$athlete public />
                    <span class="min-w-0">
                        <span class="block font-bold">{{ $athlete->full_name }}</span>
                        <span class="block text-sm text-muted">{{ collect([$athlete->club->name, $athlete->club->region->name, __($ageCategory($athlete)?->name), $athlete->weightCategory?->label, __($athlete->grade->name)])->filter()->implode(' · ') }}</span>
                    </span>
                </a>
            </li>
        @empty
            <li class="py-6 text-center text-muted">{{ $followed && $search === '' ? __('Ouvrez la fiche d’un judoka, puis « Suivre ce judoka ».') : __('Aucun judoka ne correspond.') }}</li>
        @endforelse
    </ul>
    {{ $athletes->links() }}
</div>
