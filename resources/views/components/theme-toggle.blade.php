@props(['hall' => false])
{{-- Bouton du mode clair ou sombre. Le clic est géré par <x-theme />. --}}
<button type="button" data-theme-toggle aria-pressed="false" wire:ignore aria-label="{{ __('Mode sombre') }}" title="{{ __('Mode clair ou sombre') }}"
    {{ $attributes->class(['grid size-11 shrink-0 place-items-center rounded-xl border focus-visible:outline-2 focus-visible:outline-offset-2 print:hidden', 'border-line bg-surface text-ink hover:bg-paper focus-visible:outline-brand' => ! $hall, 'border-hall/40 bg-stage/80 text-hall hover:bg-hall/20 focus-visible:outline-hall-gold' => $hall]) }}>
    <x-icon name="moon" class="theme-moon" /><x-icon name="sun" class="theme-sun" />
</button>
