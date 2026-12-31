@props(['label', 'name', 'hint' => null, 'icon' => 'upload', 'required' => false, 'wire' => true])
{{-- Choix d'un fichier. Le vrai champ, transparent, couvre la zone : le clic, le clavier et le glisser-déposer restent ceux du navigateur. --}}
@php($describedBy = trim(($hint ? "$name-hint" : '').($errors->has($name) ? " $name-error" : '')))
<div x-data="{
        picked: '', size: '', preview: '', over: false, sending: false, progress: 0,
        @if ($wire) init() { this.$wire.$watch(@js($name), (value) => value || this.show(null)); }, @endif
        destroy() { URL.revokeObjectURL(this.preview); },
        show(file) {
            URL.revokeObjectURL(this.preview);
            this.picked = file?.name ?? '';
            this.preview = file?.type.startsWith('image/') ? URL.createObjectURL(file) : '';
            const [value, unit] = file?.size >= 1e6 ? [file.size / 1048576, 'megabyte'] : [Math.max(1, (file?.size ?? 0) / 1024), 'kilobyte'];
            this.size = new Intl.NumberFormat(document.documentElement.lang, { style: 'unit', unit, maximumFractionDigits: unit === 'megabyte' ? 1 : 0 }).format(value);
        },
        remove() {
            @if ($wire) this.sending ? this.$wire.$cancelUpload(@js($name)) : this.$wire.$set(@js($name), null, false); @endif
            this.sending = false;
            this.$refs.input.value = '';
            this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
            this.$refs.input.focus();
        },
    }">
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
    <div class="group relative flex min-h-20 items-center gap-3 overflow-hidden rounded-xl border border-dashed p-3 transition has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand has-disabled:opacity-60 {{ $errors->has($name) ? 'border-flag-red bg-rose/40' : 'border-muted/50 bg-paper hover:border-brand hover:bg-brand-soft/60' }}"
        x-bind:class="{ 'border-brand! bg-brand-soft!': over, 'border-solid': picked }">
        <span class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg border border-line bg-surface text-brand">
            <x-icon :name="$icon" x-show="! preview" />
            <img alt="" style="display: none" x-show="preview" x-bind:src="preview || null" x-on:error="preview = ''" class="size-full object-cover">
        </span>
        <span class="min-w-0 flex-1 text-sm" x-show="! picked">
            <span class="font-semibold text-brand group-hover:underline">{{ __('Choisir un fichier') }}</span>
            <span class="inline-block text-muted pointer-coarse:hidden">{{ __('ou le glisser ici') }}</span>
            @if ($hint) <span id="{{ $name }}-hint" class="mt-0.5 block text-xs text-muted">{{ $hint }}</span> @endif
        </span>
        <span class="min-w-0 flex-1 text-sm" style="display: none" x-show="picked" role="status">
            <span class="block truncate font-semibold" x-text="picked" x-bind:title="picked"></span>
            <span class="block text-xs text-muted"><span x-text="sending ? progress + ' %' : size"></span> · <span class="font-semibold text-brand group-has-disabled:hidden">{{ __('Changer de fichier') }}</span></span>
        </span>
        <input id="{{ $name }}" type="file" x-ref="input" @if ($wire) wire:model="{{ $name }}" @endif
            @if ($required) required x-bind:required="! picked" @endif
            @error($name) aria-invalid="true" @enderror @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            x-on:change="show($el.files[0])" x-on:dragenter="over = true" x-on:dragleave="over = false" x-on:drop="over = false"
            x-on:livewire-upload-start="sending = true; progress = 0" x-on:livewire-upload-progress="progress = $event.detail.progress"
            x-on:livewire-upload-finish="sending = false" x-on:livewire-upload-error="sending = false; $el.value = ''; show(null)"
            {{ $attributes->class('absolute inset-0 size-full cursor-pointer opacity-0 file:cursor-pointer disabled:cursor-not-allowed') }}>
        <button type="button" style="display: none" x-show="picked" x-on:click="remove()" aria-label="{{ __('Retirer le fichier') }}" title="{{ __('Retirer le fichier') }}"
            class="relative grid size-10 shrink-0 place-items-center rounded-lg text-muted transition group-has-disabled:hidden hover:bg-rose hover:text-flag-red focus-visible:outline-2 focus-visible:outline-brand"><x-icon name="close" /></button>
        <span class="absolute inset-x-0 bottom-0 h-1 bg-soft" style="display: none" x-show="sending"><span class="block h-full bg-brand transition-[width]" x-bind:style="`width: ${progress}%`"></span></span>
    </div>
    @error($name) <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
</div>
