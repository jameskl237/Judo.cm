@props(['placeholder', 'label', 'suggestions' => []])
{{-- Champ de recherche avec propositions (trait SuggestsSearch) : souris, doigt, ou flèches puis Entrée. --}}
@php($listId = 'suggestions-'.$__livewire->getId())
<div class="relative min-w-32 flex-1 sm:min-w-52"
    x-data="{
        open: false,
        active: -1,
        options() { return [...this.$refs.list.querySelectorAll('[role=option]')]; },
        move(step) {
            const count = this.options().length;
            if (! count) return;
            this.active = this.open ? (this.active + step + count) % count : (step > 0 ? 0 : count - 1);
            this.open = true;
            this.$nextTick(() => this.options()[this.active]?.scrollIntoView({ block: 'nearest' }));
        },
        choose(option) {
            if (! option) return;
            this.close();
            this.$refs.input.value = option.dataset.value;
            this.$wire.set('search', option.dataset.value);
            this.$dispatch('suggestion-chosen');
        },
        close() { this.open = false; this.active = -1; },
    }">
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted" />
    <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $placeholder }}" aria-label="{{ $label }}" x-ref="input"
        role="combobox" autocomplete="off" aria-autocomplete="list" aria-controls="{{ $listId }}" aria-expanded="false"
        x-bind:aria-expanded="open && {{ count($suggestions) }} > 0" x-bind:aria-activedescendant="open && active >= 0 ? '{{ $listId }}-' + active : null"
        x-on:input="open = true; active = -1" x-on:click="open = true" x-on:blur="close()"
        x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)"
        x-on:keydown.enter="if (open && active >= 0) { $event.preventDefault(); choose(options()[active]) } else { close() }"
        x-on:keydown.escape="if (open) { $event.preventDefault(); close() }"
        {{ $attributes->class('input pl-11 placeholder:text-ellipsis') }}>
    <div x-ref="list" x-show="open" style="display: none">
        <ul id="{{ $listId }}" role="listbox" aria-label="{{ $label }}" @class(['absolute inset-x-0 top-full z-30 mt-1.5 max-h-80 overflow-y-auto rounded-xl border border-line bg-surface p-1.5 shadow-lg', 'hidden' => count($suggestions) === 0])>
            @foreach ($suggestions as $suggestion)
                <li id="{{ $listId }}-{{ $loop->index }}" wire:key="suggestion-{{ $loop->index }}" role="option" data-value="{{ $suggestion['label'] }}" aria-selected="false"
                    x-bind:aria-selected="active === {{ $loop->index }}" x-on:mousedown.prevent x-on:click="choose($el)"
                    class="cursor-pointer rounded-lg px-3 py-2 hover:bg-paper aria-selected:bg-brand-soft">
                    <span class="block truncate font-semibold">{{ $suggestion['label'] }}</span>
                    @if ($suggestion['hint']) <span class="block truncate text-sm text-muted">{{ $suggestion['hint'] }}</span> @endif
                </li>
            @endforeach
        </ul>
    </div>
</div>
