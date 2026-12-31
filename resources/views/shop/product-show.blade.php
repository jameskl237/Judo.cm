@php($photos = array_values($product->photo_urls))
<div class="max-w-5xl space-y-6">
    <x-page-header :title="$product->name" :subtitle="$product->kind->label()">
        @can('manage-shop') <a href="{{ route('shop.edit', $product) }}" class="btn btn-light">{{ __('Modifier') }}</a> @endcan
        <a href="{{ route('shop') }}" class="btn btn-light">{{ __('Retour à la boutique') }}</a>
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
            <section class="card" aria-labelledby="prices-title">
                <h2 id="prices-title" class="text-lg font-extrabold">{{ __('Prix') }}</h2>
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($product->variants as $variant)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3"><span>{{ $variant->label ?: __('Modèle unique') }}</span>
                            <span class="flex items-center gap-3">@unless ($variant->available) <x-badge>{{ __('Épuisé') }}</x-badge> @endunless <strong @class(['text-muted' => ! $variant->available])>{{ number_format($variant->price, 0, ',', ' ') }} FCFA</strong></span></li>
                    @endforeach
                </ul>
            </section>
            @if ($product->description) <section class="card"><h2 class="text-lg font-extrabold">{{ __('Description') }}</h2><p class="mt-2 whitespace-pre-line">{{ $product->description }}</p></section> @endif
        </div>
    </div>
</div>
