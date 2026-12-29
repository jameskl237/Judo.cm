@props(['active' => []])
{{-- Recherche et listes de choix ; sur téléphone, les choix s'ouvrent avec le bouton. active : valeurs des filtres --}}
@php($count = count(array_filter($active, fn ($value) => filled($value))))
<div x-data="{ open: false }" x-bind:class="open && 'filters-open'" {{ $attributes->class('filters filters-fold') }}>
    {{ $search ?? '' }}
    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="btn btn-light h-12 px-3.5! sm:hidden">
        <x-icon name="filter" />{{ __('Filtres') }}@if ($count) <span class="grid size-5 place-items-center rounded-full bg-brand text-xs text-white">{{ $count }}</span> @endif
    </button>
    {{ $slot }}
</div>
