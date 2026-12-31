<div class="max-w-4xl space-y-6">
    <x-page-header :title="__('Commandes')" :subtitle="$all ? __('Toutes les commandes de la boutique') : __('Vos commandes et leur état')"><a href="{{ route('shop') }}" class="btn btn-light">{{ __('Voir la boutique') }}</a></x-page-header>
    <x-status />
    @if ($all)
        <div><x-tabs :current="$status" :options="$tabs" />
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Numéro, acheteur ou club…') }}" aria-label="{{ __('Rechercher une commande') }}" class="input sm:max-w-sm"></div>
    @endif
    @if ($orders->isEmpty()) <p class="card text-center text-muted">{{ $status !== '' || $search !== '' ? __('Aucune commande ne correspond.') : __('Aucune commande pour le moment.') }}</p>
    @else
        <ul class="card divide-y divide-line py-1!">
            @foreach ($orders as $order)
                <li wire:key="{{ $order->id }}" class="relative flex flex-wrap items-center gap-x-4 gap-y-2 py-4">
                    <div class="min-w-0 flex-1 basis-60"><a href="{{ route('orders.show', $order) }}" class="font-bold after:absolute after:inset-0 hover:underline">{{ $order->number }}</a>
                        <p class="truncate text-sm text-muted">{{ $order->lines->groupBy('name')->map(fn ($lines, $name) => $lines->sum('quantity').' × '.$name)->implode(', ') }}</p>
                        <p class="text-sm text-muted">{{ $order->created_at->tz('Africa/Douala')->format(__('d/m/Y H:i')) }}@if ($all || $order->club) · {{ $order->club->name ?? $order->buyer->full_name }} @endif</p></div>
                    <strong class="whitespace-nowrap">{{ number_format($order->amount, 0, ',', ' ') }} FCFA</strong>
                    <x-badge :tone="$order->status->tone()">{{ $order->status->label() }}</x-badge>
                </li>
            @endforeach
        </ul>
        {{ $orders->links() }}
    @endif
</div>
