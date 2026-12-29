@props(['entry' => null, 'bronze' => false, 'label' => null])
{{-- Fin du tirage : le vainqueur de la catégorie et sa médaille d'or, ou celui d'une finale de bronze. --}}
<div {{ $attributes->class(['flex w-full items-center gap-3 rounded-xl border-2 p-3', 'border-flag-yellow bg-warm shadow-sm' => $entry && ! $bronze, 'border-[#c98a54] bg-[#fbf0e6] shadow-sm' => $entry && $bronze, 'border-dashed border-muted/40 bg-white' => ! $entry]) }}>
    <x-medal :won="(bool) $entry" :$bronze />
    <div class="min-w-0 flex-1 leading-tight">
        <p @class(['text-xs font-extrabold tracking-widest uppercase', 'text-warm-ink' => $entry && ! $bronze, 'text-[#7a3f12]' => $entry && $bronze, 'text-muted' => ! $entry])>{{ $label ?? __('Winner') }}</p>
        @if ($entry)
            <p class="mt-1 font-extrabold break-words">{{ $entry->person_name }}</p>
            <p class="text-xs text-muted">{{ $entry->club->name }} · {{ $bronze ? __('Médaille de bronze') : __('Médaille d’or') }}</p>
        @else
            <p class="mt-1 text-sm text-muted">{{ __('À déterminer') }}</p>
        @endif
    </div>
</div>
