@props(['label', 'name'])
<div>
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
    <select id="{{ $name }}" wire:model="{{ $name }}" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror {{ $attributes->class('input') }}>{{ $slot }}</select>
    @error($name) <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
</div>
