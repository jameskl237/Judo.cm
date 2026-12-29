@props(['place'])
{{-- La couleur double le numéro, elle ne le remplace pas. --}}
@php($tones = [1 => 'bg-flag-yellow text-black', 2 => 'bg-[#d3d7dc] text-black', 3 => 'bg-[#c98a54] text-black'])
<span class="grid size-9 shrink-0 place-items-center rounded-full font-extrabold tabular-nums {{ $tones[$place] ?? 'bg-soft text-muted' }}"><span class="sr-only">{{ match ($place) { 1 => __('Médaille d’or'), 2 => __('Médaille d’argent'), 3 => __('Médaille de bronze'), null => __('Sans place'), default => __('Place') } }} </span>{{ $place ?? '–' }}</span>
