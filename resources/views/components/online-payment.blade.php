@props(['amount', 'payment' => null, 'simulated' => false])
{{-- Mobile Money et Orange Money. Le composant Livewire fournit operator, phone, pay() et simulate(). --}}
@if ($payment?->isWaiting())
    <p wire:poll.5s class="rounded-xl bg-warm p-4 text-sm">{{ __('En attente de la réponse de l\'opérateur…') }}</p>
    @if ($simulated)
        <p class="text-sm text-muted">{{ __('Paiement simulé : aucun argent ne circule.') }}</p>
        <button type="button" wire:click="simulate(true)" class="btn btn-light">{{ __('Simuler un paiement accepté') }}</button>
        <button type="button" wire:click="simulate(false)" class="btn btn-danger">{{ __('Simuler un échec') }}</button>
    @endif
@else
    <form wire:submit="pay" class="grid gap-4">
        @if ($payment?->status === App\Enums\PaymentStatus::Failed) <p class="text-sm font-medium text-flag-red">{{ __('Le dernier paiement a échoué. Vous pouvez réessayer.') }}</p> @endif
        <x-select name="operator" :label="__('Opérateur')">
            @foreach (App\Enums\PaymentOperator::cases() as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
        </x-select>
        <x-field name="phone" :label="__('Numéro à débiter')" type="tel" :hint="__('Transmis à l\'opérateur, jamais enregistré.')" />
        <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Payer :amount FCFA', ['amount' => number_format($amount, 0, ',', ' ')]) }}</button>
    </form>
@endif
