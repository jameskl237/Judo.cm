<div class="space-y-6">
    <h1 class="text-3xl font-extrabold">Judokas{{ $clubName ? ' · '.$clubName : '' }}</h1>
    @if ($clubName) <a href="{{ route('judokas') }}" class="link">Voir tous les judokas</a> @endif
    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nom, prénom…" aria-label="Rechercher un judoka" class="input">
    <ul class="card divide-y divide-line">
        @forelse ($athletes as $athlete)
            <li wire:key="{{ $athlete->id }}">
                <a href="{{ route('judokas.show', $athlete) }}" class="flex items-center gap-4 py-4 hover:underline">
                    <x-athlete-photo :$athlete public />
                    <span class="min-w-0">
                        <span class="block font-bold">{{ $athlete->full_name }}</span>
                        <span class="block text-sm text-muted">{{ collect([$athlete->club->name, $athlete->club->region->name, $ageCategory($athlete)?->name, $athlete->weightCategory?->label, $athlete->grade->name])->filter()->implode(' · ') }}</span>
                    </span>
                </a>
            </li>
        @empty
            <li class="py-6 text-center text-muted">Aucun judoka ne correspond.</li>
        @endforelse
    </ul>
    {{ $athletes->links() }}
</div>
