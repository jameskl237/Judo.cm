@props(['selected' => null])
{{-- Fiche à droite de la liste ; sur téléphone, l'écran descend jusqu'à elle. --}}
<section wire:key="panel-{{ $selected ?? 'vide' }}" @if ($selected) x-data x-init="innerWidth < 1280 && $el.scrollIntoView({ behavior: 'smooth' })" @endif
    {{ $attributes->class(['card scroll-mt-20', 'hidden xl:block' => ! $selected]) }}>{{ $slot }}</section>
