@php($photos = array_values($product->photo_urls))
<div class="space-y-6">
    <x-page-header :title="$product->name" :subtitle="$product->kind->label()">
        @can('manage-shop') <a href="{{ route('shop.edit', $product) }}" class="btn btn-light">{{ __('Modifier') }}</a> @endcan
        <a href="{{ route('shop') }}" class="btn btn-light">{{ __('Retour à la boutique') }}</a>
        <x-cart-link />
    </x-page-header>
    <x-status />
    @unless ($product->visible) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Ce produit est masqué : les acheteurs ne le voient pas.') }}</p> @endunless
    <div class="grid items-start gap-6 lg:grid-cols-2">
        <div class="card" x-data="{ photos: @js($photos), current: 0 }">
            <div class="grid aspect-square place-items-center overflow-hidden rounded-xl bg-white text-line">
                @if ($photos) <img src="{{ $photos[0] }}" x-bind:src="photos[current]" alt="{{ $product->name }}" class="size-full object-contain"> @else <x-icon name="bag" class="size-20!" /> @endif</div>
            @if (count($photos) > 1)
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($photos as $index => $url)
                        <button type="button" x-on:click="current = {{ $index }}" x-bind:aria-pressed="current === {{ $index }}" aria-label="{{ __('Photo :number', ['number' => $index + 1]) }}"
                            class="size-16 overflow-hidden rounded-lg border-2 border-line bg-white aria-pressed:border-brand"><img src="{{ $url }}" alt="" class="size-full object-contain"></button>
                    @endforeach</div>
            @endif
        </div>
        <div class="space-y-6">
            <form wire:submit="add" class="card">
                <fieldset><legend class="text-lg font-extrabold">{{ $product->variants->count() > 1 ? __('Choisissez un modèle') : __('Prix') }}</legend>
                    <div class="mt-2 divide-y divide-line">
                        @foreach ($product->variants as $variant)
                            <label @class(['flex flex-wrap items-center justify-between gap-3 py-3', 'cursor-pointer' => $variant->available])><span class="flex items-center gap-3">
                                @if ($product->variants->count() > 1) <input type="radio" wire:model="variant" value="{{ $variant->id }}" @disabled(! $variant->available) class="size-5 accent-brand"> @endif{{ $variant->label ?: __('Modèle unique') }}</span>
                                <span class="flex items-center gap-3">@unless ($variant->available) <x-badge>{{ __('Épuisé') }}</x-badge> @endunless <strong @class(['text-muted' => ! $variant->available])>{{ number_format($variant->price, 0, ',', ' ') }} FCFA</strong></span></label>
                        @endforeach
                    </div></fieldset>
                <x-form-errors name="variant" class="mt-3" />
                @if ($product->visible && $onSale->isNotEmpty())
                    <div class="mt-4 flex flex-wrap items-end gap-3"><div class="w-24"><x-field name="quantity" :label="__('Quantité')" type="number" min="1" :max="App\Services\Shop\ShoppingCart::MAX_QUANTITY" inputmode="numeric" /></div>
                        <button class="btn btn-primary flex-1 py-3!" wire:loading.attr="disabled"><x-icon name="bag" />{{ __('Ajouter au panier') }}</button></div>
                @endif
            </form>
            @if ($product->description) <section class="card"><h2 class="text-lg font-extrabold">{{ __('Description') }}</h2><p class="mt-2 whitespace-pre-line">{{ $product->description }}</p></section> @endif
        </div>
    </div>
</div>
