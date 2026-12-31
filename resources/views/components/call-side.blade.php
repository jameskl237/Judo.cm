@props(['entry', 'from' => null, 'blue' => false, 'large' => false])
{{-- Un combattant sur l'écran d'appel : fond de la couleur de son judogi. --}}
<div @class(['min-w-0 px-[1em] py-[.55em]', 'bg-blue-700 text-white' => $blue, 'bg-white text-[#14251e]' => ! $blue])>
    <span class="sr-only">{{ $blue ? __('Bleu') : __('Blanc') }} : </span>
    @if ($entry)
        <p @class(['leading-tight font-extrabold', 'text-[1.55em]' => $large, 'text-[1.1em]' => ! $large])><span class="uppercase">{{ $entry->athlete->last_name }}</span> {{ $entry->athlete->first_name }}</p>
        <p class="text-[.85em] opacity-80">{{ $entry->club->name }}</p>
    @else
        <p @class(['leading-tight font-semibold opacity-75', 'text-[1.2em]' => $large])>{{ App\Models\Contest::sourceLabel($from) }}</p>
    @endif
</div>
