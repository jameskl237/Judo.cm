@php
    use App\Enums\LicenceStatus;
    use App\Enums\PaymentStatus;
    $money = fn (int $amount): string => number_format($amount, 0, ',', ' ').' FCFA';
@endphp
<div class="space-y-6">
    <x-page-header title="Licences" :subtitle="$counts['paid'].($counts['paid'] > 1 ? ' demandes attendent' : ' demande attend').($canDecide ? ' votre validation' : ' la validation de la fédération')">
        <button type="button" wire:click="export" wire:loading.attr="disabled" class="btn btn-light"><x-icon name="download" />Exporter</button>
        <a href="{{ route('licences.create') }}" class="btn btn-primary"><x-icon name="plus" />Nouvelle licence</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <x-tabs :current="$status" :options="['' => ['Toutes', $total], ...collect(LicenceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => [$s->label(), $counts[$s->value]]])]" />
            <div class="mb-5 flex flex-wrap gap-3">
                <x-search placeholder="Nom, n° de licence…" label="Rechercher une licence" />
                @if ($regions)
                    <select wire:model.live="region" aria-label="Filtrer par région" class="input w-auto">
                        <option value="">Toutes les régions</option>
                        @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                    </select>
                @endif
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
                <table class="table-list">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>Titulaire</th><th class="hidden md:table-cell">Type</th><th class="hidden sm:table-cell">Paiement</th><th>Statut</th><th class="hidden md:table-cell">Demande</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($licences as $licence)
                            <tr wire:key="{{ $licence->id }}" @class(['row-selected' => $selectedId === $licence->id])>
                                <td><button type="button" wire:click="select('{{ $licence->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                    <x-avatar :initials="($licence->athlete ?? $licence->user)->initials" />
                                    <span><span class="block font-bold">{{ $licence->holder_name }}</span><span class="block text-sm text-muted">{{ $licence->club->name }} · {{ $licence->club->region->name }}</span></span>
                                </button></td>
                                <td class="hidden md:table-cell">{{ $licence->function->label() }}</td>
                                <td class="hidden sm:table-cell">{{ $licence->payment?->status->label() ?? '—' }}<span class="block text-sm text-muted">{{ $licence->payment?->operator->label() }}</span></td>
                                <td><x-licence-status :status="$licence->currentStatus()" /></td>
                                <td class="hidden md:table-cell">{{ $licence->created_at->format('d/m/Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">Aucune licence ne correspond.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $licences->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">Choisissez une licence pour voir le dossier.</p>
            @else
                @php
                    $current = $selected->currentStatus();
                    $payment = $selected->payment;
                    $waiting = $current === LicenceStatus::Requested && $payment?->status === PaymentStatus::Pending;
                @endphp
                <div class="mb-4 flex items-center justify-between gap-3"><h2 class="text-lg font-extrabold">Demande de licence</h2><x-licence-status :status="$current" /></div>
                <article class="relative overflow-hidden rounded-2xl bg-linear-to-br from-brand to-brand-dark p-5 pb-6 text-white">
                    <svg viewBox="0 0 24 24" class="absolute -top-3 -right-3 size-32 fill-white/10" aria-hidden="true"><path d="m12 1 3 7.5 8 .6-6.1 5.2 2 7.9-6.9-4.3-6.9 4.3 2-7.9L1 9.1l8-.6z" /></svg>
                    <p class="text-xs font-bold tracking-wider uppercase">Licence {{ Str::lower($selected->function->label()) }} · {{ $selected->season->name }}</p>
                    <div class="mt-4 flex items-center gap-3">
                        @if ($selected->athlete) <x-athlete-photo :athlete="$selected->athlete" size="size-14 text-lg" /> @else <x-avatar :initials="$selected->user->initials" size="size-14 text-lg" /> @endif
                        <div class="min-w-0"><p class="text-lg font-extrabold break-words">{{ $selected->holder_name }}</p><p class="text-sm text-white/85">{{ $selected->club->name }} · {{ $selected->club->region->name }}</p></div>
                    </div>
                    <dl class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                        @foreach (array_filter(['N°' => $selected->number ?? 'À la validation', 'Poids' => $selected->athlete?->weightCategory?->label, 'Grade' => $selected->athlete?->grade->name]) as $label => $value)
                            <div><dt class="text-white/75">{{ $label }}</dt><dd class="font-bold">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    <x-flag class="absolute inset-x-0 bottom-0" />
                </article>
                <h3 class="eyebrow mt-5">Contrôles du dossier</h3>
                <ul class="mt-2 divide-y divide-line border-y border-line text-sm">
                    @foreach (array_filter([
                        ['Paiement', $current !== LicenceStatus::Requested, $payment ? $money($selected->amount).' · '.$payment->operator->label().' · '.($payment->receipt_number ? 'reçu '.$payment->receipt_number : $payment->status->label()) : $money($selected->amount)],
                        $selected->athlete ? ['Photo', (bool) $selected->athlete->photo_path, $selected->athlete->photo_path ? 'Fournie' : 'Absente de la fiche'] : null,
                        $selected->athlete?->isMinor() ? ['Accord parental', (bool) $selected->athlete->guardian_consented_at, $selected->athlete->guardian_consented_at?->format('d/m/Y') ?? 'Manquant'] : null,
                    ]) as [$label, $ok, $detail])
                        <li class="flex items-center gap-3 py-2.5">
                            <span @class(['grid size-8 shrink-0 place-items-center rounded-full', 'bg-brand-soft text-brand' => $ok, 'bg-warm text-warm-ink' => ! $ok])><x-icon :name="$ok ? 'check' : 'alert'" class="size-4!" /></span>
                            <span><span class="block font-bold">{{ $label }}</span><span class="text-muted">{{ $detail }}</span></span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-sm text-muted">Valable jusqu'au {{ $selected->season->ends_on->isoFormat('LL') }}</p>
                @if ($current === LicenceStatus::Refused)
                    <p class="mt-4 rounded-xl bg-rose p-4 text-sm"><strong>Motif du refus :</strong> {{ $selected->refusal_reason }}</p>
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
                        <button type="button" wire:click="approve" wire:loading.attr="disabled" class="btn btn-primary"><x-icon name="check" />Valider la licence</button>
                        <form wire:submit="refuse" class="grid gap-3 border-t border-line pt-4">
                            <x-field name="reason" label="Motif du refus" maxlength="500" />
                            <button class="btn btn-danger" wire:loading.attr="disabled"><x-icon name="close" />Refuser</button>
                        </form>
                    @elseif ($current === LicenceStatus::Refused && ! $selected->season->isOver())
                        <button type="button" wire:click="resubmit" class="btn btn-primary">Représenter la demande</button>
                        <p class="text-sm text-muted">Corrigez d'abord le dossier. Il n'y a rien à repayer.</p>
                    @endif
                    @if ($selected->card_url) <a href="{{ $selected->card_url }}" target="_blank" class="btn btn-primary">Licence numérique</a> @endif
                    @if ($payment?->receipt_url) <a href="{{ $payment->receipt_url }}" target="_blank" class="btn btn-light">Reçu de paiement</a> @endif
                </div>
            @endif
        </x-panel>
    </div>
</div>
