@props(['places'])
{{-- Places définitives d'une catégorie : la couleur double le numéro, elle ne le remplace pas. --}}
<ol {{ $attributes->class('divide-y divide-line') }}>
    @foreach ($places as ['place' => $place, 'entry' => $entry])
        <li class="flex items-center gap-3 py-2.5">
            <x-place :$place />
            <span class="min-w-0 flex-1 leading-tight"><a href="{{ route('judokas.show', $entry->athlete) }}" @class(['hover:underline', 'font-bold' => $place <= 3, 'font-semibold' => $place > 3])>{{ $entry->person_name }}</a><span class="block text-sm text-muted">{{ $entry->club->name }}</span></span>
            <span class="shrink-0 rounded border-t-2 border-flag-green bg-soft px-1.5 py-0.5 text-xs font-semibold" title="{{ $entry->club->region->name }}">{{ $entry->club->region->code }}</span>
        </li>
    @endforeach
</ol>
