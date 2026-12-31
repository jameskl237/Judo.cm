@php($money = fn (int $amount): string => number_format($amount, 0, ',', ' ').' FCFA')
<div class="max-w-4xl space-y-6">
    <x-page-header :title="$order->number" :subtitle="$order->created_at->tz('Africa/Douala')->format(__('d/m/Y H:i'))"><a href="{{ route('orders') }}" class="btn btn-light">{{ __('Retour aux commandes') }}</a></x-page-header>
    <x-status />
    <div class="grid items-start gap-6 lg:grid-cols-[1fr_22rem]">
        <section class="card" aria-labelledby="lines-title">
            <div class="flex items-center justify-between gap-3"><h2 id="lines-title" class="text-lg font-extrabold">{{ __('Articles') }}</h2><x-badge :tone="$order->status->tone()">{{ $order->status->label() }}</x-badge></div>
            <ul class="mt-2 divide-y divide-line">
                @foreach ($order->lines as $line)
                    <li class="flex items-start justify-between gap-4 py-3"><div class="min-w-0"><p class="font-bold break-words">{{ $line->name }}</p>
                        <p class="text-sm text-muted">{{ implode(' · ', array_filter([$line->variant, $line->quantity.' × '.$money($line->price)])) }}</p></div>
                        <strong class="whitespace-nowrap">{{ $money($line->total) }}</strong></li>
                @endforeach
                <li class="flex justify-between gap-4 py-3 text-lg font-extrabold"><span>{{ __('Total') }}</span><span class="whitespace-nowrap">{{ $money($order->amount) }}</span></li>
            </ul>
        </section>
        <div class="space-y-6">
            <section class="card"><h2 class="mb-3 text-lg font-extrabold">{{ __('Acheteur') }}</h2>
                <x-details :rows="array_filter([__('Nom') => $order->buyer->full_name, __('Club') => $order->club?->name, __('Téléphone') => $order->buyer->phone])" />
                @if ($order->note) <p class="mt-3 text-sm whitespace-pre-line text-muted">{{ $order->note }}</p> @endif</section>
            @if ($payable)
                <section class="card grid gap-4"><h2 class="text-lg font-extrabold">{{ __('Paiement') }}</h2>
                    <x-form-errors name="payment" />
                    <x-online-payment :amount="$order->amount" :payment="$order->payment" :$simulated />
                    @unless ($order->payment?->isWaiting()) <button type="button" wire:click="cancel" wire:confirm="{{ __('Annuler cette commande ?') }}" class="link justify-self-start text-sm">{{ __('Annuler la commande') }}</button> @endunless
                </section>
            @elseif ($order->paid_at)
                <section class="card grid gap-3"><h2 class="text-lg font-extrabold">{{ __('Paiement') }}</h2>
                    <p class="text-sm text-muted">{{ __('Payée le :date', ['date' => $order->paid_at->tz('Africa/Douala')->format(__('d/m/Y H:i'))]) }}</p>
                    @if ($order->payment?->receipt_url) <a href="{{ $order->payment->receipt_url }}" target="_blank" class="btn btn-primary"><x-icon name="download" />{{ __('Reçu de paiement') }}</a> @endif</section>
            @endif
        </div>
    </div>
</div>
