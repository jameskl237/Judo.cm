@props(['selected' => null])
{{-- Fiche à droite de la liste ; quand la place manque, un panneau qui monte du bas de l'écran. --}}
@if ($selected)
    <div wire:key="backdrop" class="sheet-backdrop" wire:click="$set('selectedId', null)" aria-hidden="true"></div>
@endif
<section wire:key="panel-{{ $selected ?? 'vide' }}"
    @if ($selected) tabindex="-1" x-data="{ from: null }" x-init="innerWidth < 1280 && $el.focus({ preventScroll: true })" x-on:keydown.escape.window="innerWidth < 1280 && $wire.$set('selectedId', null)" @endif
    {{ $attributes->class(['card outline-none', 'sheet' => $selected, 'hidden xl:block' => ! $selected]) }}>
    @if ($selected)
        <div class="sticky top-0 z-10 -mx-4 mb-2 flex touch-none items-center bg-surface px-4 pt-3 pb-1 sm:-mx-6 sm:px-6 xl:hidden"
            x-on:touchstart="from = $event.touches[0].clientY" x-on:touchend="from !== null && $event.changedTouches[0].clientY - from > 60 && $wire.$set('selectedId', null); from = null">
            <span class="absolute top-2 left-1/2 h-1.5 w-11 -translate-x-1/2 rounded-full bg-line" aria-hidden="true"></span>
            <button type="button" wire:click="$set('selectedId', null)" class="ml-auto grid size-11 place-items-center rounded-full bg-paper text-muted active:bg-soft" aria-label="{{ __('Fermer la fiche') }}"><x-icon name="close" /></button>
        </div>
    @endif
    {{ $slot }}
</section>
