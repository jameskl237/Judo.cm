@props(['name' => 'code', 'label' => __('Code à 6 chiffres')])
{{-- Un seul vrai champ, invisible, posé sur six cases : le collage et le remplissage automatique fonctionnent. --}}
<div x-data="{ code: $wire.entangle('{{ $name }}'), focused: false }">
    <label for="{{ $name }}" class="sr-only">{{ $label }}</label>
    <div class="relative">
        <div class="grid grid-cols-6 gap-2 sm:gap-3" aria-hidden="true">
            @for ($i = 0; $i < 6; $i++)
                <span class="grid h-14 place-items-center rounded-xl border-2 bg-surface text-2xl font-extrabold"
                    :class="focused && Math.min(code.length, 5) === {{ $i }} ? 'border-brand' : 'border-line'" x-text="code[{{ $i }}] ?? ''"></span>
            @endfor
        </div>
        <input id="{{ $name }}" x-model="code" x-on:input="code = $el.value.replace(/\D/g, '').slice(0, 6)" x-on:focus="focused = true" x-on:blur="focused = false"
            inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus required class="absolute inset-0 w-full cursor-text opacity-0"
            @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    </div>
    @error($name) <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
</div>
