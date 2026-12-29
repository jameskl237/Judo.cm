@props(['contest', 'seeds', 'named' => false])
{{-- named : ajoute le nom du combat, quand la colonne ne le dit pas. --}}
<div {{ $attributes->class(['w-full overflow-hidden rounded-lg border bg-white', 'border-line shadow-xs' => $contest->white, 'border-dashed border-muted/50' => ! $contest->white]) }}>
    <x-draw-side :entry="$contest->white" :from="$contest->white_from" :$seeds />
    @unless ($contest->isBye()) <x-draw-side :entry="$contest->blue" :from="$contest->blue_from" :$seeds blue /> @endunless
    <p class="bg-paper px-3 py-1.5 text-xs font-semibold text-muted">{{ $named ? $contest->label().' · ' : '' }}{{ $contest->isBye() ? ($contest->phase === App\Enums\ContestPhase::Bronze ? 'médaille sans combat' : ($contest->round === 2 ? 'Vainqueur sans combat' : 'Exempt')) : 'Combat '.$contest->number }}</p>
</div>
