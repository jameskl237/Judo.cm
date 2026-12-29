@props(['label', 'name' => 'password', 'meter' => false])
<div x-data="{ show: false, value: '', get score() {
    return this.value.length < 10 || ! /\p{L}/u.test(this.value) || ! /\d/.test(this.value) ? (this.value ? 1 : 0)
        : 2 + (this.value.length >= 12) + (/[^\p{L}\d]/u.test(this.value) || this.value.length >= 16);
} }">
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
    <div class="relative">
        <x-icon name="lock" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted" />
        <input id="{{ $name }}" type="password" x-bind:type="show ? 'text' : 'password'" wire:model="{{ $name }}" x-on:input="value = $el.value"
            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror {{ $attributes->class('input px-11') }}>
        <button type="button" x-on:click="show = ! show" x-bind:aria-pressed="show" aria-label="{{ __('Afficher le mot de passe') }}" class="absolute top-1/2 right-2 -translate-y-1/2 rounded-lg p-1.5 text-muted aria-pressed:text-brand"><x-icon name="eye" /></button>
    </div>
    @error($name) <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
    @if ($meter)
        <div class="mt-2 grid grid-cols-4 gap-1.5" aria-hidden="true">
            @for ($i = 1; $i <= 4; $i++) <i class="h-1 rounded-full" :class="score >= {{ $i }} ? (score === 1 ? 'bg-flag-red' : 'bg-brand') : 'bg-line'"></i> @endfor
        </div>
        <p class="mt-1.5 text-sm text-muted" x-text="@js([__('10 caractères au moins, avec des lettres et des chiffres.'), __('Trop simple : 10 caractères au moins, lettres et chiffres.'), __('Mot de passe accepté'), __('Mot de passe solide'), __('Mot de passe très solide')])[score]">{{ __('10 caractères au moins, avec des lettres et des chiffres.') }}</p>
    @endif
</div>
