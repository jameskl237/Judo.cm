@php($money = fn (int $amount): string => number_format($amount, 0, ',', ' ').' FCFA')
<div class="max-w-5xl space-y-6">
    <x-page-header :title="__('Commander les dossards')" :subtitle="$event->title.' · '.$event->dates"><a href="{{ route('events.show', $event) }}" class="btn btn-light">{{ __('Retour à l’événement') }}</a></x-page-header>
    <x-form-errors name="cart" />
    @if ($clubs->count() > 1)
        <div class="max-w-sm"><x-select name="club_id" :label="__('Club')" wire:model.live="club_id">@foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }}</option> @endforeach</x-select></div>
    @endif
    @if (! $open) <p class="card text-muted">{{ __('Les dossards se commandent pour une compétition publiée et pas encore terminée.') }}</p>
    @elseif ($variants->isEmpty()) <p class="card text-muted">{{ __('La boutique ne vend pas de dossard pour le moment.') }}</p>
    @elseif ($entries->isEmpty()) <p class="card text-muted">{{ __('Aucun athlète engagé pour le moment. Les frais d’engagement doivent être payés.') }}</p>
    @else
        <form wire:submit="order({{ $total }})" class="grid items-start gap-6 lg:grid-cols-[1fr_22rem]">
            <section class="card min-w-0" aria-labelledby="athletes-title">
                <h2 id="athletes-title" class="text-lg font-extrabold">{{ __('Athlètes engagés') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Cochez les athlètes et vérifiez le nom à imprimer.') }}</p>
                <x-form-errors name="printed" class="mt-3" />
                <ul class="mt-3 divide-y divide-line">
                    @foreach ($entries as $entry)
                        <li wire:key="{{ $entry->id }}" class="flex flex-wrap items-center gap-3 py-3">
                            <label class="flex min-w-0 flex-1 basis-56 cursor-pointer items-center gap-3"><input type="checkbox" wire:model.live="chosen" value="{{ $entry->id }}" class="size-5 shrink-0 accent-brand">
                                <span class="min-w-0"><span class="block font-bold break-words">{{ $entry->person_name }}</span><span class="block text-sm text-muted">{{ $entry->category?->label }}</span></span></label>
                            @if (in_array($entry->id, $ordered, true)) <x-badge tone="blue">{{ __('Déjà commandé') }}</x-badge> @endif
                            <div class="w-full sm:w-52"><input type="text" wire:model="printed.{{ $entry->id }}" maxlength="30" aria-label="{{ __('Nom à imprimer pour :name', ['name' => $entry->person_name]) }}" class="input font-semibold">
                                @error("printed.{$entry->id}") <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
                        </li>
                    @endforeach
                </ul>
            </section>
            <section class="card grid gap-4">
                <fieldset><legend class="text-lg font-extrabold">{{ __('Dossards') }}</legend>
                    <p class="mt-1 text-sm text-muted">{{ __('Un de chaque modèle coché, pour chaque athlète.') }}</p>
                    <div class="mt-2 divide-y divide-line">
                        @foreach ($variants as $variant)
                            <label class="flex cursor-pointer items-center gap-3 py-3"><input type="checkbox" wire:model.live="models" value="{{ $variant->id }}" class="size-5 shrink-0 accent-brand">
                                <span class="min-w-0 flex-1 break-words">{{ implode(' · ', array_filter([$variant->product->name, $variant->label])) }}
                                    @if ($variant->stock !== null && $variant->stock < max($count, 6)) <span class="block text-sm font-semibold text-flag-red">{{ __('Il en reste :count', ['count' => $variant->stock]) }}</span> @endif</span><strong class="whitespace-nowrap">{{ $money($variant->price) }}</strong></label>
                        @endforeach
                    </div></fieldset>
                <x-form-errors name="models" />
                <div><label for="note" class="mb-1.5 block text-sm font-semibold">{{ __('Message pour la fédération (facultatif)') }}</label>
                    <textarea id="note" wire:model="note" rows="2" maxlength="500" class="input"></textarea>
                    @error('note') <p class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
                <p class="flex items-baseline justify-between gap-3 border-t border-line pt-4"><span>{{ $count > 1 ? __(':count athlètes', ['count' => $count]) : __(':count athlète', ['count' => $count]) }}</span><strong class="text-xl">{{ $money($total) }}</strong></p>
                <button class="btn btn-primary" wire:loading.attr="disabled" @disabled(! $total)>{{ __('Commander') }}</button>
                <p class="text-sm text-muted">{{ __('Le paiement se fait à l’étape suivante, par Mobile Money ou Orange Money.') }}</p>
            </section>
        </form>
    @endif
</div>
