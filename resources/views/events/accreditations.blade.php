@php($printable = $event->status === App\Enums\EventStatus::Published && ! $event->isOver())
<div class="space-y-6">
    <x-page-header :title="__('Accréditations')" :subtitle="__(':title · :total:choice · :ready avec photo · :value sans photo', ['title' => $event->title, 'total' => $total, 'choice' => $total > 1 ? ' '.__('badges') : ' '.__('badge'), 'ready' => $ready, 'value' => $total - $ready])">
        <a href="{{ route('events.show', $event) }}" class="btn btn-light">{{ __('Retour à l’événement') }}</a>
        @if ($printable && $ready < $total) <button type="button" wire:click="remind" wire:loading.attr="disabled" class="btn btn-light"><x-icon name="megaphone" />{{ __('Demander les photos') }}</button> @endif
    </x-page-header>
    <x-status />
    <x-form-errors name="badges" />
    @if (! $printable) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Les badges s’impriment quand l’événement est publié, et jusqu’à sa fin.') }}</p> @endif
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_25rem]">
        <section class="card min-w-0">
            <x-tabs :current="$kind" :options="['' => [__('Tous'), $total], ...$kinds]" :label="__('Filtrer par type de badge')" />
            <div class="mb-3"><x-search :placeholder="__('Nom, club…')" :label="__('Rechercher un badge')" :$suggestions /></div>
            <ul class="divide-y divide-line">
                @forelse ($badges as $badge)
                    <li wire:key="{{ $badge->key }}" @class(['flex items-center gap-3 px-2 py-3', 'row-selected' => $current?->key === $badge->key])>
                        <input type="checkbox" wire:model="selected" value="{{ $badge->key }}" aria-label="{{ __('Sélectionner :full_name', ['full_name' => $badge->person->full_name]) }}" class="size-5 shrink-0 accent-brand" @disabled($badge->problem)>
                        <button type="button" wire:click="preview('{{ $badge->key }}')" class="flex min-w-0 flex-1 flex-wrap items-center gap-3 text-left hover:opacity-75">
                            <x-athlete-photo :athlete="$badge->person" />
                            <span class="min-w-0 flex-1 basis-52"><span class="block font-bold">{{ $badge->person->full_name }}</span><span class="block text-sm text-muted">{{ $badge->role() }} · {{ $badge->structure }}</span></span>
                            <x-badge :tone="$badge->problem ? 'red' : ($badge->hasPhoto() ? 'green' : 'yellow')">{{ $badge->problem ?? ($badge->hasPhoto() ? __('Prêt') : __('Photo manquante')) }}</x-badge>
                        </button>
                    </li>
                @empty
                    <li class="py-8 text-center text-muted">{{ __('Aucun badge. Ils apparaissent après la validation des engagements et les désignations.') }}</li>
                @endforelse
            </ul>
        </section>
        <aside class="card">
            <div class="mb-4 flex items-center justify-between"><h2 class="text-lg font-extrabold">{{ __('Aperçu du badge') }}</h2><span class="text-sm text-muted">{{ __('Format A6') }}</span></div>
            @if ($current)
                <div class="flex justify-center" wire:key="preview-{{ $current->key }}"><x-event-badge :badge="$current" :$qrCode class="rounded-2xl border border-line shadow-lg [zoom:.7]" /></div>
            @endif
            @if ($printable && $total)
                <form method="POST" action="{{ route('events.badges.print', $event) }}" target="_blank" class="mt-5">@csrf
                    <input type="hidden" name="badges" x-bind:value="$wire.selected.join(',')" value="{{ implode(',', $selected) }}">
                    <button x-bind:disabled="! $wire.selected.length" class="btn btn-primary w-full"><x-icon name="download" /><span>{{ __('Imprimer la sélection (') }}<span x-text="$wire.selected.length">{{ count($selected) }}</span>)</span></button>
                </form>
                <p class="mt-3 text-sm text-muted">{{ __('Quatre badges par feuille A4. Sans photo, le badge porte les initiales.') }}</p>
            @endif
        </aside>
    </div>
</div>
