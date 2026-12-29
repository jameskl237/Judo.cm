@props(['entry', 'from' => null, 'seeds', 'blue' => false, 'result' => null, 'lost' => false])
{{-- Un combattant : couleur, région, nom et tête de série ; ou d'où il viendra. result : le motif, chez le vainqueur. --}}
<div class="flex min-h-11 items-center gap-2 border-b border-line pr-2">
    <span @class(['w-2 shrink-0 self-stretch border-r border-line', 'bg-blue-800' => $blue, 'bg-white' => ! $blue])><span class="sr-only">{{ $blue ? __('Bleu') : __('Blanc') }}</span></span>
    @if ($entry)
        <span class="shrink-0 rounded border-t-2 border-flag-green bg-soft px-1.5 py-0.5 text-xs font-semibold" title="{{ $entry->club->region->name }}">{{ $entry->club->region->code }}</span>
        <span class="min-w-0 flex-1 py-1 leading-tight"><span @class(['block text-sm', 'font-bold' => ! $lost, 'text-muted' => $lost])>{{ $entry->person_name }}</span><span class="block text-xs text-muted">{{ $entry->club->name }}</span></span>
        @isset ($seeds[$entry->id]) <span class="shrink-0 rounded bg-flag-red px-1.5 py-0.5 text-xs font-bold text-white" title="{{ __('Tête de série :seeds', ['seeds' => $seeds[$entry->id]]) }}">{{ __('TS:seeds', ['seeds' => $seeds[$entry->id]]) }}</span> @endisset
        @if ($result) <span class="shrink-0 rounded bg-black px-1.5 py-0.5 text-xs font-bold text-white uppercase"><span class="sr-only">{{ __('Vainqueur :') }} </span>{{ $result }}</span> @endif
    @elseif ($from)
        <span class="py-1 text-sm text-muted">{{ App\Models\Contest::sourceLabel($from) }}</span>
    @endif
</div>
