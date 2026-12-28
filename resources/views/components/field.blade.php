@props(['label', 'name', 'type' => 'text', 'hint' => null, 'icon' => null])
<div>
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
    <div class="relative">
        @if ($icon) <x-icon :name="$icon" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted" /> @endif
        <input id="{{ $name }}" type="{{ $type }}" wire:model="{{ $name }}"
            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
            {{ $attributes->class(['input', 'pl-11' => $icon]) }}>
    </div>
    @if ($errors->has($name))
        <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $errors->first($name) }}</p>
    @elseif ($hint)
        <p class="mt-1.5 text-sm text-muted">{{ $hint }}</p>
    @endif
</div>
