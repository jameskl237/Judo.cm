@php($money = fn (int $amount): string => number_format($amount, 0, ',', ' ').' FCFA')
<div class="space-y-6">
    <x-page-header :title="__('Panier')"><a href="{{ route('shop') }}" class="btn btn-light">{{ __('Continuer mes achats') }}</a></x-page-header>
    <x-form-errors name="cart" />
    @if ($variants->isEmpty())
        <p class="card text-center text-muted">{{ __('Votre panier est vide.') }} <a href="{{ route('shop') }}" class="link">{{ __('Voir la boutique') }}</a></p>
    @else
        <div class="grid items-start gap-6 lg:grid-cols-[1fr_22rem]">
            <ul class="card divide-y divide-line py-1!">
                @foreach ($variants as $variant)
                    <li wire:key="{{ $variant->id }}" class="flex flex-wrap items-center gap-4 py-4">
                        <span class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-line bg-white text-line">
                            @if ($url = Arr::first($variant->product->photo_urls)) <img src="{{ $url }}" alt="" class="size-full object-contain"> @else <x-icon name="bag" class="size-8!" /> @endif</span>
                        <div class="min-w-0 flex-1 basis-40"><a href="{{ route('shop.show', $variant->product) }}" class="font-bold break-words hover:underline">{{ $variant->product->name }}</a>
                            <p class="text-sm text-muted">{{ implode(' · ', array_filter([$variant->label, $money($variant->price)])) }}</p>
                            @if ($variant->stock !== null && $items[$variant->id] > $variant->stock) <p class="text-sm font-semibold text-flag-red">{{ __('Il en reste :count', ['count' => $variant->stock]) }}</p> @endif</div>
                        <div class="flex items-center gap-3 max-sm:w-full max-sm:justify-between">
                            <input type="number" min="1" max="{{ min($variant->stock ?? PHP_INT_MAX, App\Services\Shop\ShoppingCart::MAX_QUANTITY) }}" inputmode="numeric" value="{{ $items[$variant->id] }}" wire:key="{{ $variant->id }}-{{ $items[$variant->id] }}"
                                x-on:change="$wire.change('{{ $variant->id }}', Math.max(1, parseInt($el.value) || 1))" aria-label="{{ __('Quantité de :name', ['name' => trim($variant->product->name.' '.$variant->label)]) }}" class="input w-20! text-center">
                            <strong class="min-w-28 text-right whitespace-nowrap">{{ $money($variant->price * $items[$variant->id]) }}</strong>
                            <button type="button" wire:click="change('{{ $variant->id }}', 0)" aria-label="{{ __('Retirer :name', ['name' => trim($variant->product->name.' '.$variant->label)]) }}" title="{{ __('Retirer') }}" class="grid size-10 place-items-center rounded-lg text-muted hover:bg-rose hover:text-flag-red"><x-icon name="close" /></button>
                        </div>
                    </li>
                @endforeach
            </ul>
            <section class="card space-y-4" aria-labelledby="total-title">
                <div class="flex items-baseline justify-between gap-3"><h2 id="total-title" class="text-lg font-extrabold">{{ __('Total') }}</h2><strong class="text-xl">{{ $money($total) }}</strong></div>
                @guest
                    <p class="text-sm text-muted">{{ __('Pour commander, connectez-vous. Vous n’avez pas de compte ? Créez un compte client : votre panier vous attend.') }}</p>
                    <button type="button" wire:click="identify('login')" class="btn btn-primary w-full">{{ __('Se connecter pour commander') }}</button>
                    <button type="button" wire:click="identify('register')" class="btn btn-light w-full">{{ __('Créer un compte client') }}</button>
                @elseif (! $canOrder)
                    <p class="rounded-xl bg-warm p-4 text-sm text-warm-ink">{{ __('Ce compte consulte la boutique sans pouvoir acheter. Utilisez un compte client.') }}</p>
                @else
                    <form wire:submit="order({{ $total }})" class="grid gap-4">
                        @if ($clubs->isNotEmpty())
                            <x-select name="club_id" :label="__('Pour qui ?')"><option value="">{{ __('Pour moi') }}</option>
                                @foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }}</option> @endforeach</x-select>
                        @endif
                        <div><label for="note" class="mb-1.5 block text-sm font-semibold">{{ __('Message pour la fédération (facultatif)') }}</label>
                            <textarea id="note" wire:model="note" rows="3" maxlength="500" class="input"></textarea>
                            @error('note') <p class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
                        <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Commander') }}</button>
                        <p class="text-sm text-muted">{{ __('Le paiement se fait à l’étape suivante, par Mobile Money ou Orange Money.') }}</p>
                    </form>
                @endguest
            </section>
        </div>
    @endif
</div>
