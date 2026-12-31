@php($money = fn (int $amount): string => number_format($amount, 0, ',', ' ').' FCFA')
<div class="max-w-4xl space-y-6">
    <x-page-header :title="$order->number" :subtitle="$order->created_at->tz('Africa/Douala')->format(__('d/m/Y H:i'))"><a href="{{ route('orders') }}" class="btn btn-light">{{ __('Retour aux commandes') }}</a></x-page-header>
    <x-status />
    <div class="grid items-start gap-6 lg:grid-cols-[1fr_22rem]">
        <div class="min-w-0 space-y-6">
        <section class="card" aria-labelledby="lines-title">
            <div class="flex items-center justify-between gap-3"><h2 id="lines-title" class="text-lg font-extrabold">{{ __('Articles') }}</h2><x-badge :tone="$order->status->tone()">{{ $order->status->label() }}</x-badge></div>
            <ul class="mt-2 divide-y divide-line">
                @foreach ($order->lines as $line)
                    <li class="flex items-start justify-between gap-4 py-3"><div class="min-w-0"><p class="font-bold break-words">{{ $line->name }}</p>
                        <p class="text-sm text-muted">{{ implode(' · ', array_filter([$line->variant, $line->quantity.' × '.$money($line->price)])) }}</p>
                        @if ($line->printed) <p class="text-sm">{{ __('À imprimer :') }} <strong>{{ $line->printed }}</strong></p> @endif</div>
                        <strong class="whitespace-nowrap">{{ $money($line->total) }}</strong></li>
                @endforeach
                <li class="flex justify-between gap-4 py-3 text-lg font-extrabold"><span>{{ __('Total') }}</span><span class="whitespace-nowrap">{{ $money($order->amount) }}</span></li>
            </ul>
        </section>
        @if ($order->paid_at)
            <section class="card" aria-labelledby="steps-title"><h2 id="steps-title" class="text-lg font-extrabold">{{ __('Suivi') }}</h2>
                <ol class="mt-3 grid grid-cols-4 gap-2 text-center text-xs font-semibold sm:text-sm">
                    @foreach ([App\Enums\OrderStatus::Paid, App\Enums\OrderStatus::Preparing, App\Enums\OrderStatus::Ready, App\Enums\OrderStatus::Delivered] as $index => $step)
                        @php($reached ??= true)
                        <li @if ($step === $order->status) aria-current="step" @endif @class(['text-brand-dark' => $reached, 'text-muted' => ! $reached])><span @class(['mb-2 block h-2 rounded-full', 'bg-brand' => $reached, 'bg-soft' => ! $reached])></span>{{ $step->label() }}</li>
                        @if ($step === $order->status) @php($reached = false) @endif
                    @endforeach
                </ol>
                <ul class="mt-4 divide-y divide-line border-t border-line text-sm">
                    @foreach ([[$order->created_at, __('Commande passée'), null], [$order->paid_at, __('Payée'), null], ...$order->steps->map(fn ($step) => [$step->created_at, $step->status->label(), $step->message])] as [$date, $label, $text])
                        <li class="flex flex-wrap justify-between gap-x-4 py-2.5"><span class="font-semibold">{{ $label }}</span><span class="text-muted">{{ $date->tz('Africa/Douala')->format(__('d/m/Y H:i')) }}</span>@if ($text) <p class="w-full break-words text-muted">{{ $text }}</p> @endif</li>
                    @endforeach
                </ul></section>
        @endif
        </div>
        <div class="space-y-6">
            @if ($manages && ($order->status->next() || $order->status->previous()))
                <section class="card grid gap-4"><h2 class="text-lg font-extrabold">{{ __('Traiter la commande') }}</h2>
                    <x-form-errors name="status" />
                    <div><label for="message" class="mb-1.5 block text-sm font-semibold">{{ __('Message à l’acheteur (facultatif)') }}</label>
                        <textarea id="message" wire:model="message" rows="2" maxlength="300" placeholder="{{ __('Par exemple : où et quand retirer la commande') }}" class="input"></textarea>
                        @error('message') <p class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
                    @if ($next = $order->status->next()) <button type="button" wire:click="move('{{ $next->value }}')" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Passer à « :status »', ['status' => $next->label()]) }}</button> @endif
                    @if ($previous = $order->status->previous()) <button type="button" wire:click="move('{{ $previous->value }}')" wire:confirm="{{ __('Revenir à « :status » ? L’acheteur sera prévenu.', ['status' => $previous->label()]) }}" class="link justify-self-start text-sm">{{ __('Erreur ? Revenir à « :status »', ['status' => $previous->label()]) }}</button> @endif
                </section>
            @endif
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
