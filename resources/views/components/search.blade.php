@props(['placeholder', 'label'])
<div class="relative min-w-32 flex-1 sm:min-w-52">
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted" />
    <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $placeholder }}" aria-label="{{ $label }}" class="input pl-11 placeholder:text-ellipsis">
</div>
