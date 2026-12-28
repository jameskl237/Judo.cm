@php
    use App\Enums\LicenceStatus;
    use App\Enums\PaymentStatus;
    $money = fn (int $amount): string => number_format($amount, 0, ',', ' ').' FCFA';
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">Licences</h1>
            <p class="mt-1 text-muted">{{ $counts['paid'] }} {{ $counts['paid'] > 1 ? 'demandes attendent' : 'demande attend' }} la validation de la fédération</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('licences.check') }}" class="btn btn-light">Vérifier une licence</a>
            <a href="{{ route('licences.create') }}" class="btn btn-primary">+ Nouvelle licence</a>
        </div>
    </div>
    <x-status />
    <div class="grid items-start gap-6 xl:grid-cols-[1fr_24rem]">
        <section class="card min-w-0">
            <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="Filtrer par statut">
                @foreach (['' => ['Toutes', $total], ...collect(LicenceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => [$s->label(), $counts[$s->value]]])] as $value => [$label, $count])
                    <button type="button" wire:click="filter('{{ $value }}')" aria-pressed="{{ $status === $value ? 'true' : 'false' }}"
                        class="rounded-xl border border-line px-3 py-2 text-sm font-semibold text-muted aria-pressed:bg-brand-soft aria-pressed:text-brand-dark">{{ $label }} · {{ $count }}</button>
                @endforeach
            </div>
            <div class="mb-5 flex flex-wrap gap-3">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nom, n° de licence…" aria-label="Rechercher une licence" class="input min-w-56 flex-1">
                <select wire:model.live="function" aria-label="Filtrer par type" class="input w-auto">
                    <option value="">Tous les types</option>
                    @foreach ($functions as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="season" aria-label="Filtrer par saison" class="input w-auto">
                    <option value="">Toutes les saisons</option>
                    @foreach ($seasons as $option) <option value="{{ $option->id }}">Saison {{ $option->name }}</option> @endforeach
                </select>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th class="p-3">Titulaire</th><th class="p-3">Type</th><th class="p-3">Paiement</th><th class="p-3">Statut</th><th class="p-3">Demande</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($licences as $licence)
                            <tr wire:key="{{ $licence->id }}" @class(['bg-brand-soft' => $selectedId === $licence->id])>
                                <td class="p-3"><button type="button" wire:click="select('{{ $licence->id }}')" class="text-left hover:underline">
                                    <span class="block font-bold">{{ $licence->holder_name }}</span><span class="block text-sm text-muted">{{ $licence->club->name }} · {{ $licence->club->region->name }}</span>
                                </button></td>
                                <td class="p-3">{{ $licence->function->label() }}</td>
                                <td class="p-3">{{ $licence->payment?->status->label() ?? '—' }}<span class="block text-sm text-muted">{{ $licence->payment?->operator->label() }}</span></td>
                                <td class="p-3"><x-licence-status :status="$licence->currentStatus()" /></td>
                                <td class="p-3">{{ $licence->created_at->format('d/m/Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">Aucune licence ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $licences->links() }}</div>
        </section>
        <section class="card">
            @if (! $selected)
                <p class="text-muted">Choisissez une licence pour voir le dossier.</p>
            @else
                @php
                    $current = $selected->currentStatus();
                    $payment = $selected->payment;
                    $waiting = $current === LicenceStatus::Requested && $payment?->status === PaymentStatus::Pending;
                @endphp
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="eyebrow">Licence {{ Str::lower($selected->function->label()) }} · {{ $selected->season->name }}</p>
                        <h2 class="mt-1 text-xl font-extrabold break-words">{{ $selected->holder_name }}</h2>
                        <p class="text-sm text-muted">{{ $selected->club->name }} · {{ $selected->club->region->name }}</p>
                    </div>
                    <x-licence-status :status="$current" />
                </div>
                <dl class="mt-6 divide-y divide-line border-y border-line text-sm">
                    @foreach ([
                        'N° de licence' => $selected->number,
                        'Montant' => $money($selected->amount),
                        'Paiement' => $payment ? $payment->operator->label().' · '.$payment->status->label() : null,
                        'Reçu' => $payment?->receipt_number,
                        ...($selected->athlete ? [
                            'Grade' => $selected->athlete->grade->name,
                            'Poids' => $selected->athlete->weightCategory?->label,
                            'Photo' => $selected->athlete->photo_path ? 'Fournie' : 'Absente',
                            ...($selected->athlete->isMinor() ? ['Accord parental' => $selected->athlete->guardian_consented_at?->format('d/m/Y')] : []),
                        ] : []),
                        "Valable jusqu'au" => $selected->season->ends_on->format('d/m/Y'),
                    ] as $label => $value)
                        <div class="flex justify-between gap-4 py-3"><dt class="text-muted">{{ $label }}</dt><dd class="min-w-0 text-right font-semibold break-words">{{ $value ?? '—' }}</dd></div>
                    @endforeach
                </dl>
                @if ($current === LicenceStatus::Refused)
                    <p class="mt-4 rounded-xl bg-red-50 p-4 text-sm"><strong>Motif du refus :</strong> {{ $selected->refusal_reason }}</p>
                @endif
                @foreach (['payment', 'status'] as $key)
                    @error($key) <p class="mt-4 text-sm font-medium text-flag-red" role="alert">{{ $message }}</p> @enderror
                @endforeach
                <div class="mt-6 grid gap-3" wire:key="actions-{{ $selected->id }}-{{ $current->value }}">
                    @if ($waiting)
                        <p wire:poll.5s class="rounded-xl bg-warm p-4 text-sm">En attente de la réponse de l'opérateur…</p>
                        @if ($simulated)
                            <p class="text-sm text-muted">Paiement simulé : aucun argent ne circule.</p>
                            <button type="button" wire:click="simulate(true)" class="btn btn-light">Simuler un paiement accepté</button>
                            <button type="button" wire:click="simulate(false)" class="btn btn-danger">Simuler un échec</button>
                        @endif
                    @elseif ($current === LicenceStatus::Requested)
                        <form wire:submit="pay" class="grid gap-4">
                            @if ($payment?->status === PaymentStatus::Failed) <p class="text-sm font-medium text-flag-red">Le dernier paiement a échoué. Vous pouvez réessayer.</p> @endif
                            <x-select name="operator" label="Opérateur">
                                @foreach (App\Enums\PaymentOperator::cases() as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                            </x-select>
                            <x-field name="phone" label="Numéro à débiter" type="tel" hint="Transmis à l'opérateur, jamais enregistré." />
                            <button class="btn btn-primary" wire:loading.attr="disabled">Payer {{ $money($selected->amount) }}</button>
                        </form>
                    @elseif ($current === LicenceStatus::Paid && $canDecide)
                        <button type="button" wire:click="approve" wire:loading.attr="disabled" class="btn btn-primary">Valider la licence</button>
                        <form wire:submit="refuse" class="grid gap-3 border-t border-line pt-4">
                            <x-field name="reason" label="Motif du refus" maxlength="500" />
                            <button class="btn btn-danger" wire:loading.attr="disabled">Refuser</button>
                        </form>
                    @elseif ($current === LicenceStatus::Refused && ! $selected->season->isOver())
                        <button type="button" wire:click="resubmit" class="btn btn-primary">Représenter la demande</button>
                        <p class="text-sm text-muted">Corrigez d'abord le dossier. Il n'y a rien à repayer.</p>
                    @endif
                    @if ($selected->card_url) <a href="{{ $selected->card_url }}" target="_blank" class="btn btn-primary">Licence numérique</a> @endif
                    @if ($payment?->receipt_url) <a href="{{ $payment->receipt_url }}" target="_blank" class="btn btn-light">Reçu de paiement</a> @endif
                </div>
            @endif
        </section>
    </div>
</div>
