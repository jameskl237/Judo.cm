@props(['places'])
{{-- Places définitives d'une catégorie : la couleur double le numéro, elle ne le remplace pas. --}}
@php($tones = [1 => 'bg-flag-yellow text-black', 2 => 'bg-[#d3d7dc] text-black', 3 => 'bg-[#c98a54] text-black'])
<ol {{ $attributes->class('divide-y divide-line') }}>
    @foreach ($places as ['place' => $place, 'entry' => $entry])
        <li class="flex items-center gap-3 py-2.5">
            <span class="grid size-9 shrink-0 place-items-center rounded-full font-extrabold tabular-nums {{ $tones[$place] ?? 'bg-soft text-muted' }}"><span class="sr-only">{{ match ($place) { 1 => __('Médaille d’or'), 2 => __('Médaille d’argent'), 3 => __('Médaille de bronze'), default => __('Place') } }} </span>{{ $place }}</span>
            <span class="min-w-0 flex-1 leading-tight"><a href="{{ route('judokas.show', $entry->athlete) }}" @class(['hover:underline', 'font-bold' => $place <= 3, 'font-semibold' => $place > 3])>{{ $entry->person_name }}</a><span class="block text-sm text-muted">{{ $entry->club->name }}</span></span>
            <span class="shrink-0 rounded border-t-2 border-flag-green bg-soft px-1.5 py-0.5 text-xs font-semibold" title="{{ $entry->club->region->name }}">{{ $entry->club->region->code }}</span>
        </li>
    @endforeach
</ol>
