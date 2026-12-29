@php
    $money = fn (int $amount): string => number_format($amount, 0, ',', ' ');
    $share = fn (string $operator): string => $totals['received'] ? round(100 * $totals['operators'][$operator] / $totals['received']).' %' : '—';
@endphp
<div class="space-y-6">
    <x-page-header :title="__('Paiements')" :subtitle="__('Mobile Money et Orange Money · confirmés par l\'opérateur')">
        <button type="button" wire:click="export" wire:loading.attr="disabled" class="btn btn-light"><x-icon name="download" />{{ __('Export comptable') }}</button>
    </x-page-header>
    <div class="grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-4">
        <x-stat :label="__('Encaissé')" :value="$money($totals['received'])" icon="cash">FCFA · {{ $totals['count'] }} {{ $totals['count'] > 1 ? __('paiements') : __('paiement') }}</x-stat>
        <x-stat :label="__('MTN Mobile Money')" :value="$share('mtn')" icon="phone" tone="yellow">{{ $money($totals['operators']['mtn']) }} FCFA</x-stat>
        <x-stat :label="__('Orange Money')" :value="$share('orange')" icon="phone" tone="red">{{ $money($totals['operators']['orange']) }} FCFA</x-stat>
        <x-stat :label="__('En attente')" :value="$totals['pending']" icon="clock" tone="blue">{{ __('réponse de l\'opérateur') }}</x-stat>
    </div>
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <x-tabs :current="$status" :options="['' => [__('Tous'), null], ...collect($statuses)->mapWithKeys(fn ($s) => [$s->value => [$s->label(), null]])]" />
            <div class="mb-4 flex flex-wrap gap-3">
                <x-search :placeholder="__('Reçu, club, titulaire…')" :label="__('Rechercher un paiement')" />
                <select wire:model.live="operator" aria-label="{{ __('Filtrer par opérateur') }}" class="input w-auto"><option value="">{{ __('Tous les opérateurs') }}</option>
                    @foreach ($operators as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="month" aria-label="{{ __('Filtrer par mois') }}" class="input w-auto"><option value="">{{ __('Tous les mois') }}</option>
                    @foreach ($months as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                </select>
            </div>
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead class="eyebrow border-b border-line"><tr><th>{{ __('Payeur · objet') }}</th><th class="hidden sm:table-cell">{{ __('Opérateur') }}</th><th class="text-right">FCFA</th><th>{{ __('Statut') }}</th><th class="hidden md:table-cell">{{ __('Date') }}</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($payments as $payment)
                            <tr wire:key="{{ $payment->id }}" @class(['row-selected' => $selectedId === $payment->id])>
                                <td><button type="button" wire:click="select('{{ $payment->id }}')" class="text-left hover:underline"><span class="block font-bold">{{ $payment->payer_name }}</span><span class="block text-sm text-muted">{{ $payment->payable?->holder_name }}</span></button></td>
                                <td class="hidden sm:table-cell">{{ $payment->operator->label() }}</td>
                                <td class="text-right font-bold whitespace-nowrap">{{ $money($payment->amount) }}</td>
                                <td><x-payment-status :status="$payment->status" /></td>
                                <td class="hidden text-sm whitespace-nowrap text-muted md:table-cell">{{ $payment->created_at->tz('Africa/Douala')->format(__('d/m/Y H:i')) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">{{ __('Aucun paiement ne correspond.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $payments->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">{{ __('Choisissez un paiement pour voir le détail.') }}</p>
            @else
                <div class="mb-4 flex items-start justify-between gap-3"><h2 class="text-lg font-extrabold">{{ $selected->receipt_number ? __('Reçu :receipt_number', ['receipt_number' => $selected->receipt_number]) : __('Paiement sans reçu') }}</h2><x-payment-status :status="$selected->status" /></div>
                <x-details :rows="[
                    __('Payeur') => $selected->payer_name,
                    __('Objet') => $selected->payable?->paymentLabel(),
                    __('Montant') => $money($selected->amount).' FCFA',
                    __('Opérateur') => $selected->operator->label(),
                    __('Transaction') => $selected->provider_reference,
                    __('Demandé par') => $selected->payer->full_name,
                    __('Date') => $selected->created_at->tz('Africa/Douala')->format(__('d/m/Y H:i')),
                    __('Confirmé') => $selected->confirmed_at?->tz('Africa/Douala')->format(__('d/m/Y H:i')),
                ]" />
                <div class="mt-5 grid gap-3">
                    @if ($selected->receipt_url) <a href="{{ $selected->receipt_url }}" target="_blank" class="btn btn-primary"><x-icon name="download" />{{ __('Reçu de paiement') }}</a> @endif
                    @if ($selected->payable) <a href="{{ $selected->payable->paymentUrl() }}" class="btn btn-light">{{ __('Voir le dossier') }}</a> @endif
                </div>
            @endif
        </x-panel>
    </div>
</div>
