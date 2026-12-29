@props(['options', 'current', 'action' => 'filter', 'label' => __('Filtrer par statut')])
{{-- options : valeur => [libellé, nombre ou null] --}}
<div class="mb-4"><div class="inline-flex max-w-full flex-wrap gap-1 rounded-2xl bg-soft p-1" role="group" aria-label="{{ $label }}">
    @foreach ($options as $value => [$text, $count])
        <button type="button" wire:click="{{ $action }}('{{ $value }}')" aria-pressed="{{ $current === (string) $value ? 'true' : 'false' }}"
            class="flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-semibold whitespace-nowrap text-muted aria-pressed:bg-white aria-pressed:text-ink aria-pressed:shadow-sm">{{ $text }}
            @if ($count !== null) <span class="rounded-full bg-paper px-2 py-0.5 text-xs">{{ $count }}</span> @endif
        </button>
    @endforeach
</div></div>
