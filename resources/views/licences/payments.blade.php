@php
    $money = fn (int $amount): string => number_format($amount, 0, ',', ' ');
    $share = fn (string $operator): string => $totals['received'] ? round(100 * $totals['operators'][$operator] / $totals['received']).' %' : '—';
@endphp
<div class="space-y-6">
    <x-page-header title="Paiements" subtitle="Mobile Money et Orange Money · confirmés par l'opérateur">
        <button type="button" wire:click="export" wire:loading.attr="disabled" class="btn btn-light"><x-icon name="download" />Export comptable</button>
    </x-page-header>
    <div class="grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-4">
        <x-stat label="Encaissé" :value="$money($totals['received'])" icon="cash">FCFA · {{ $totals['count'] }} {{ $totals['count'] > 1 ? 'paiements' : 'paiement' }}</x-stat>
        <x-stat label="MTN Mobile Money" :value="$share('mtn')" icon="phone" tone="yellow">{{ $money($totals['operators']['mtn']) }} FCFA</x-stat>
        <x-stat label="Orange Money" :value="$share('orange')" icon="phone" tone="red">{{ $money($totals['operators']['orange']) }} FCFA</x-stat>
        <x-stat label="En attente" :value="$totals['pending']" icon="clock" tone="blue">réponse de l'opérateur</x-stat>
    </div>
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <x-tabs :current="$status" :options="['' => ['Tous', null], ...collect($statuses)->mapWithKeys(fn ($s) => [$s->value => [$s->label(), null]])]" />
            <div class="mb-4 flex flex-wrap gap-3">
                <x-search placeholder="Reçu, club, titulaire…" label="Rechercher un paiement" />
                <select wire:model.live="operator" aria-label="Filtrer par opérateur" class="input w-auto"><option value="">Tous les opérateurs</option>
                    @foreach ($operators as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="month" aria-label="Filtrer par mois" class="input w-auto"><option value="">Tous les mois</option>
                    @foreach ($months as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                </select>
            </div>
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead class="eyebrow border-b border-line"><tr><th>Payeur · objet</th><th class="hidden sm:table-cell">Opérateur</th><th class="text-right">FCFA</th><th>Statut</th><th class="hidden md:table-cell">Date</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($payments as $payment)
                            <tr wire:key="{{ $payment->id }}" @class(['row-selected' => $selectedId === $payment->id])>
                                <td><button type="button" wire:click="select('{{ $payment->id }}')" class="text-left hover:underline"><span class="block font-bold">{{ $payment->payable?->payerName() ?? '—' }}</span><span class="block text-sm text-muted">{{ $payment->payable?->holder_name }}</span></button></td>
                                <td class="hidden sm:table-cell">{{ $payment->operator->label() }}</td>
                                <td class="text-right font-bold whitespace-nowrap">{{ $money($payment->amount) }}</td>
                                <td><x-payment-status :status="$payment->status" /></td>
                                <td class="hidden text-sm whitespace-nowrap text-muted md:table-cell">{{ $payment->created_at->tz('Africa/Douala')->format('d/m/Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">Aucun paiement ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $payments->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">Choisissez un paiement pour voir le détail.</p>
            @else
                <div class="mb-4 flex items-start justify-between gap-3"><h2 class="text-lg font-extrabold">{{ $selected->receipt_number ? 'Reçu '.$selected->receipt_number : 'Paiement sans reçu' }}</h2><x-payment-status :status="$selected->status" /></div>
                <x-details :rows="[
                    'Payeur' => $selected->payable?->payerName(),
                    'Objet' => $selected->payable?->paymentLabel(),
                    'Montant' => $money($selected->amount).' FCFA',
                    'Opérateur' => $selected->operator->label(),
                    'Transaction' => $selected->provider_reference,
                    'Demandé par' => $selected->payer->full_name,
                    'Date' => $selected->created_at->tz('Africa/Douala')->format('d/m/Y H:i'),
                    'Confirmé' => $selected->confirmed_at?->tz('Africa/Douala')->format('d/m/Y H:i'),
                ]" />
                <div class="mt-5 grid gap-3">
                    @if ($selected->receipt_url) <a href="{{ $selected->receipt_url }}" target="_blank" class="btn btn-primary"><x-icon name="download" />Reçu de paiement</a> @endif
                    @if ($selected->payable) <a href="{{ route('licences', ['licence' => $selected->payable->id]) }}" class="btn btn-light">Voir la licence</a> @endif
                </div>
            @endif
        </x-panel>
    </div>
</div>
