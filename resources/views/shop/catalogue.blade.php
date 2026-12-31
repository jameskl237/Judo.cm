<div class="space-y-6">
    <x-page-header :title="__('Boutique')" :subtitle="__('Le matériel de la fédération : judogis, ceintures et dossards.')">
        <x-cart-link />
        @can('manage-shop') <a href="{{ route('shop.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouveau produit') }}</a> @endcan
    </x-page-header>
    <x-status />
    <x-filters :active="[$kind]">
        <x-slot:search><input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Nom du produit…') }}" aria-label="{{ __('Rechercher un produit') }}" class="input flex-1 sm:max-w-sm"></x-slot:search>
        <select wire:model.live="kind" aria-label="{{ __('Type de produit') }}" class="input"><option value="">{{ __('Tous les produits') }}</option>
            @foreach (App\Enums\ProductKind::cases() as $row) <option value="{{ $row->value }}">{{ $row->label() }}</option> @endforeach</select>
    </x-filters>
    @if ($products->isEmpty())
        <p class="card text-center text-muted">{{ $filtered ? __('Aucun produit ne correspond.') : __('Aucun produit pour le moment.') }}</p>
    @else
        <ul class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($products as $product)
                <li wire:key="{{ $product->id }}" class="card relative flex flex-col overflow-hidden p-0! hover:border-brand">
                    <span class="grid aspect-square place-items-center bg-white text-line">
                        @if ($url = Arr::first($product->photo_urls)) <img src="{{ $url }}" alt="" loading="lazy" class="size-full object-contain"> @else <x-icon name="bag" class="size-14!" /> @endif</span>
                    <div class="flex flex-1 flex-col border-t border-line p-3 sm:p-4"><p class="text-xs text-muted">{{ $product->kind->label() }}</p>
                        <a href="{{ route('shop.show', $product) }}" class="font-extrabold break-words after:absolute after:inset-0">{{ $product->name }}</a>
                        <p class="mt-auto pt-2 text-sm font-semibold text-brand">{{ $product->price_label }}</p>
                        @unless ($product->visible) <p class="mt-2"><x-badge>{{ __('Masqué') }}</x-badge></p> @endunless
                        @if (Gate::allows('manage-shop') && $out = $product->variants->where('stock', '===', 0)->count()) <p class="mt-2"><x-badge tone="red">{{ __('Modèles épuisés : :count', ['count' => $out]) }}</x-badge></p> @endif</div>
                </li>
            @endforeach
        </ul>
        {{ $products->links() }}
    @endif
</div>
