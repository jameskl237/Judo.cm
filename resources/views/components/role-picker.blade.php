@props(['assignable', 'disabled' => false])
<fieldset class="flex flex-wrap gap-2" @disabled($disabled)>
    <legend class="sr-only">{{ __('Rôles') }}</legend>
    @foreach ($assignable as $role)
        <label class="cursor-pointer rounded-full border border-line px-4 py-2 text-sm font-semibold text-muted has-checked:border-brand/40 has-checked:bg-brand-soft has-checked:text-brand-dark has-focus-visible:outline-2 has-focus-visible:outline-brand has-disabled:cursor-not-allowed">
            <input type="checkbox" class="sr-only" value="{{ $role->value }}" wire:model="roles">{{ $role->label() }}
        </label>
    @endforeach
</fieldset>
@error('roles') <p class="mt-2 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
