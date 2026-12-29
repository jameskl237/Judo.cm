@props(['placeholder', 'label'])
<div class="relative col-span-full min-w-52 flex-1">
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted" />
    <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $placeholder }}" aria-label="{{ $label }}" class="input pl-11">
</div>
