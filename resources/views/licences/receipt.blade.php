@component('layouts.public', ['title' => 'Reçu '.$payment->receipt_number])
    <article class="card mx-auto max-w-xl">
        <p class="eyebrow">Reçu de paiement</p>
        <h1 class="mt-1 text-3xl font-extrabold">N° {{ $payment->receipt_number }}</h1>
        @if ($payment->provider === 'simulated')
            <p class="mt-4 rounded-xl bg-warm p-4 text-sm font-semibold">Paiement simulé : ce reçu n'a aucune valeur.</p>
        @endif
        <dl class="mt-6 divide-y divide-line border-y border-line">
            @foreach ([
                'Payé par' => $payment->payable->payerName(),
                'Objet' => $payment->payable->paymentLabel(),
                'Montant' => number_format($payment->amount, 0, ',', ' ').' FCFA',
                'Opérateur' => $payment->operator->label(),
                'Transaction' => $payment->provider_reference,
                'Date' => $payment->confirmed_at->timezone('Africa/Douala')->format('d/m/Y H:i'),
            ] as $label => $value)
                <div class="flex justify-between gap-4 py-3"><dt class="text-muted">{{ $label }}</dt><dd class="min-w-0 text-right font-semibold break-words">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <button type="button" onclick="window.print()" class="btn btn-primary mt-6 w-full print:hidden">Imprimer ou enregistrer en PDF</button>
    </article>
@endcomponent
