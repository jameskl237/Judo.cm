@php
    use App\Enums\LicenceStatus;
    $money = fn (int $amount): string => number_format($amount, 0, ',', ' ').' FCFA';
@endphp
<div class="space-y-6">
    <x-page-header :title="__('Licences')" :subtitle="$counts['paid'].($counts['paid'] > 1 ? ' '.__('demandes attendent') : ' '.__('demande attend')).($canDecide ? ' '.__('votre validation') : ' '.__('la validation de la fédération'))">
        <button type="button" wire:click="export" wire:loading.attr="disabled" class="btn btn-light"><x-icon name="download" />{{ __('Exporter') }}</button>
        <a href="{{ route('licences.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouvelle licence') }}</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <x-tabs :current="$status" :options="['' => [__('Toutes'), $total], ...collect(LicenceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => [$s->label(), $counts[$s->value]]])]" />
            <x-filters class="mb-5" :active="[$region, $function, $season]">
                <x-slot:search><x-search :placeholder="__('Nom, n° de licence…')" :label="__('Rechercher une licence')" :$suggestions /></x-slot:search>
                @if ($regions)
                    <select wire:model.live="region" aria-label="{{ __('Filtrer par région') }}" class="input">
                        <option value="">{{ __('Toutes les régions') }}</option>
                        @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
                    </select>
                @endif
                <select wire:model.live="function" aria-label="{{ __('Filtrer par type') }}" class="input">
                    <option value="">{{ __('Tous les types') }}</option>
                    @foreach ($functions as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                </select>
                <select wire:model.live="season" aria-label="{{ __('Filtrer par saison') }}" class="input">
                    <option value="">{{ __('Toutes les saisons') }}</option>
                    @foreach ($seasons as $option) <option value="{{ $option->id }}">{{ __('Saison :option', ['option' => $option->name]) }}</option> @endforeach
                </select>
            </x-filters>
            <div class="table-box">
                <table class="table-list table-tap">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>{{ __('Titulaire') }}</th><th>{{ __('Type') }}</th><th>{{ __('Paiement') }}</th><th>{{ __('Statut') }}</th><th>{{ __('Demande') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($licences as $licence)
                            <tr wire:key="{{ $licence->id }}" @class(['row-selected' => $selectedId === $licence->id])>
                                <td class="cell-main"><button type="button" wire:click="select('{{ $licence->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                    <x-avatar :initials="($licence->athlete ?? $licence->user)->initials" />
                                    <span><span class="block font-bold">{{ $licence->holder_name }}</span><span class="block text-sm text-muted">{{ $licence->club->name }} · {{ $licence->club->region->name }}</span></span>
                                </button></td>
                                <td data-label="{{ __('Type') }}">{{ $licence->function->label() }}</td>
                                <td data-label="{{ __('Paiement') }}">{{ $licence->payment?->status->label() ?? '—' }}<span class="cell-sub text-sm text-muted">{{ $licence->payment?->operator->label() }}</span></td>
                                <td class="cell-keep"><x-licence-status :status="$licence->currentStatus()" /></td>
                                <td data-label="{{ __('Demande') }}">{{ $licence->created_at->format(__('d/m/Y')) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">{{ __('Aucune licence ne correspond.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $licences->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">{{ __('Choisissez une licence pour voir le dossier.') }}</p>
            @else
                @php
                    $current = $selected->currentStatus();
                    $payment = $selected->payment;
                @endphp
                <div class="mb-4 flex items-center justify-between gap-3"><h2 class="text-lg font-extrabold">{{ __('Demande de licence') }}</h2><x-licence-status :status="$current" /></div>
                <article class="relative overflow-hidden rounded-2xl bg-linear-to-br from-brand to-brand-dark p-5 pb-6 text-white">
                    <svg viewBox="0 0 24 24" class="absolute -top-3 -right-3 size-32 fill-white/10" aria-hidden="true"><path d="m12 1 3 7.5 8 .6-6.1 5.2 2 7.9-6.9-4.3-6.9 4.3 2-7.9L1 9.1l8-.6z" /></svg>
                    <p class="text-xs font-bold tracking-wider uppercase">{{ __('Licence :lower · :season', ['lower' => Str::lower($selected->function->label()), 'season' => $selected->season->name]) }}</p>
                    <div class="mt-4 flex items-center gap-3">
                        @if ($selected->athlete) <x-athlete-photo :athlete="$selected->athlete" size="size-14 text-lg" /> @else <x-avatar :initials="$selected->user->initials" size="size-14 text-lg" /> @endif
                        <div class="min-w-0"><p class="text-lg font-extrabold break-words">{{ $selected->holder_name }}</p><p class="text-sm text-white/85">{{ $selected->club->name }} · {{ $selected->club->region->name }}</p></div>
                    </div>
                    <dl class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                        @foreach (array_filter(['N°' => $selected->number ?? __('À la validation'), __('Poids') => $selected->athlete?->weightCategory?->label, __('Grade') => __($selected->athlete?->grade->name)]) as $label => $value)
                            <div><dt class="text-white/75">{{ $label }}</dt><dd class="font-bold">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    <x-flag class="absolute inset-x-0 bottom-0" />
                </article>
                <h3 class="eyebrow mt-5">{{ __('Contrôles du dossier') }}</h3>
                <ul class="mt-2 divide-y divide-line border-y border-line text-sm">
                    @foreach (array_filter([
                        [__('Paiement'), $current !== LicenceStatus::Requested, $payment ? $money($selected->amount).' · '.$payment->operator->label().' · '.($payment->receipt_number ? __('reçu :receipt_number', ['receipt_number' => $payment->receipt_number]) : $payment->status->label()) : $money($selected->amount)],
                        $selected->athlete ? [__('Photo'), (bool) $selected->athlete->photo_path, $selected->athlete->photo_path ? __('Fournie') : __('Absente de la fiche')] : null,
                        $selected->athlete?->isMinor() ? [__('Accord parental'), (bool) $selected->athlete->guardian_consented_at, $selected->athlete->guardian_consented_at?->format(__('d/m/Y')) ?? __('Manquant')] : null,
                    ]) as [$label, $ok, $detail])
                        <li class="flex items-center gap-3 py-2.5">
                            <span @class(['grid size-8 shrink-0 place-items-center rounded-full', 'bg-brand-soft text-brand' => $ok, 'bg-warm text-warm-ink' => ! $ok])><x-icon :name="$ok ? 'check' : 'alert'" class="size-4!" /></span>
                            <span><span class="block font-bold">{{ $label }}</span><span class="text-muted">{{ $detail }}</span></span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-sm text-muted">{{ __('Valable jusqu\'au :date', ['date' => $selected->season->ends_on->isoFormat(__('D MMMM YYYY'))]) }}</p>
                @if ($current === LicenceStatus::Refused)
                    <p class="mt-4 rounded-xl bg-rose p-4 text-sm"><strong>{{ __('Motif du refus :') }}</strong> {{ $selected->refusal_reason }}</p>
                @endif
                @foreach (['payment', 'status'] as $key)
                    @error($key) <p class="mt-4 text-sm font-medium text-flag-red" role="alert">{{ $message }}</p> @enderror
                @endforeach
                <div class="mt-6 grid gap-3" wire:key="actions-{{ $selected->id }}-{{ $current->value }}">
                    @if ($current === LicenceStatus::Requested)
                        <x-online-payment :amount="$selected->amount" :$payment :$simulated />
                    @elseif ($current === LicenceStatus::Paid && $canDecide)
                        <button type="button" wire:click="approve" wire:loading.attr="disabled" class="btn btn-primary"><x-icon name="check" />{{ __('Valider la licence') }}</button>
                        <form wire:submit="refuse" class="grid gap-3 border-t border-line pt-4">
                            <x-field name="reason" :label="__('Motif du refus')" maxlength="500" />
                            <button class="btn btn-danger" wire:loading.attr="disabled"><x-icon name="close" />{{ __('Refuser') }}</button>
                        </form>
                    @elseif ($current === LicenceStatus::Refused && ! $selected->season->isOver())
                        <button type="button" wire:click="resubmit" class="btn btn-primary">{{ __('Représenter la demande') }}</button>
                        <p class="text-sm text-muted">{{ __('Corrigez d\'abord le dossier. Il n\'y a rien à repayer.') }}</p>
                    @endif
                    @if ($selected->card_url) <a href="{{ $selected->card_url }}" target="_blank" class="btn btn-primary">{{ __('Licence numérique') }}</a> @endif
                    @if ($payment?->receipt_url) <a href="{{ $payment->receipt_url }}" target="_blank" class="btn btn-light">{{ __('Reçu de paiement') }}</a> @endif
                </div>
            @endif
        </x-panel>
    </div>
</div>
