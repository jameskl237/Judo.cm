@props(['label', 'name', 'type' => 'text', 'hint' => null])
<div>
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
    <input id="{{ $name }}" type="{{ $type }}" wire:model="{{ $name }}"
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->class('input') }}>
    @if ($errors->has($name))
        <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $errors->first($name) }}</p>
    @elseif ($hint)
        <p class="mt-1.5 text-sm text-muted">{{ $hint }}</p>
    @endif
</div>
