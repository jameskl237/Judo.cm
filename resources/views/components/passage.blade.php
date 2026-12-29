@props(['contest', 'club' => '', 'before' => null, 'time' => null, 'tatami' => false])
{{-- Un combat de l'ordre de passage : heure probable, attente et combattants. --}}
<li {{ $attributes->class('flex gap-4 py-3.5') }}>
    <p class="w-16 shrink-0"><strong class="block text-lg leading-tight tabular-nums">{{ $contest->called_at ? 'Appelé' : $time->timezone('Africa/Douala')->format('H:i') }}</strong>
        @if ($tatami) <span class="text-sm font-semibold text-brand-dark">Tatami {{ $contest->tatami }}</span> @endif</p>
    <div class="min-w-0 flex-1">
        <p class="text-sm text-muted">{{ $contest->draw->category->label }} · {{ $contest->label() }} · combat {{ $contest->number }}</p>
        @foreach ([['Blanc', $contest->white, $contest->white_from, 'bg-white'], ['Bleu', $contest->blue, $contest->blue_from, 'bg-blue-800']] as [$color, $entry, $from, $class])
            <p class="mt-1 flex items-center gap-2"><i class="size-3 shrink-0 rounded-sm border border-muted/60 {{ $class }}"></i><span class="sr-only">{{ $color }} : </span>
                @if ($entry) <span class="min-w-0"><span @class(['font-bold' => $entry->club_id === $club, 'font-semibold' => $entry->club_id !== $club])>{{ $entry->person_name }}</span> <span class="text-sm text-muted">{{ $entry->club->name }}</span></span> @else <span class="text-sm text-muted">{{ App\Models\Contest::sourceLabel($from) }}</span> @endif</p>
        @endforeach
        @if ($before !== null) <p @class(['mt-1.5 text-sm font-semibold', 'text-flag-red' => $before === 0, 'text-warm-ink' => $before > 0 && $before < 3, 'text-muted' => $before >= 3])>{{ $before === 0 ? 'Prochain combat : présentez-vous au tatami' : ($before === 1 ? '1 combat avant' : "{$before} combats avant") }}</p> @endif
    </div>
</li>
