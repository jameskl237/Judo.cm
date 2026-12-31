@php($count = app(App\Services\Shop\ShoppingCart::class)->count())
<a href="{{ route('shop.cart') }}" {{ $attributes->class('btn btn-light') }}><x-icon name="bag" />{{ __('Panier') }}@if ($count) <span class="grid min-w-6 place-items-center rounded-full bg-brand px-1.5 text-sm text-white">{{ $count }}</span> @endif</a>
