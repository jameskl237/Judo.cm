@props(['name'])
<div>
    <label class="flex items-start gap-3 text-sm">
        <input type="checkbox" wire:model="{{ $name }}" {{ $attributes->class('mt-0.5 size-5 shrink-0 accent-brand') }}>
        <span>{{ $slot }}</span>
    </label>
    @error($name) <p class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
</div>
