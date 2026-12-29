@php use App\Enums\TransferStatus; @endphp
<div class="space-y-6">
    <x-page-header :title="__('Transferts')" :subtitle="__('Le club d\'arrivée accepte, puis la fédération valide')">
        <a href="{{ route('athletes') }}" class="btn btn-light">{{ __('Tous les athlètes') }}</a>
    </x-page-header>
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_25rem]">
        <section class="card min-w-0">
            <x-tabs :current="$status" :options="['' => [__('Tous'), $counts->sum()], ...collect(TransferStatus::cases())->mapWithKeys(fn ($s) => [$s->value => [$s->label(), $counts[$s->value]]])]" />
            <div class="table-box">
                <table class="table-list table-tap">
                    <thead class="eyebrow border-b border-line"><tr>
                        <th>{{ __('Athlète') }}</th><th>{{ __('Mouvement') }}</th>@if ($clubIds !== null)<th>{{ __('Sens') }}</th>@endif<th>{{ __('Demandé le') }}</th><th>{{ __('Statut') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($transfers as $transfer)
                            <tr wire:key="{{ $transfer->id }}" @class(['row-selected' => $selectedId === $transfer->id])>
                                <td class="cell-main"><button type="button" wire:click="select('{{ $transfer->id }}')" class="flex items-center gap-3 text-left hover:opacity-75">
                                    <x-avatar :initials="$transfer->athlete->initials" />
                                    <span><span class="block font-bold">{{ $transfer->athlete->full_name }}</span><span class="block text-sm text-muted sm:hidden">{{ $transfer->fromClub->name }} → {{ $transfer->toClub->name }}</span></span>
                                </button></td>
                                <td>{{ $transfer->fromClub->name }} → {{ $transfer->toClub->name }}</td>
                                @if ($clubIds !== null)
                                    <td data-label="{{ __('Sens') }}">{{ in_array($transfer->to_club_id, $clubIds, true) ? __('Arrivée') : __('Départ') }}</td>
                                @endif
                                <td data-label="{{ __('Demandé le') }}">{{ $transfer->created_at->format(__('d/m/Y')) }}</td>
                                <td class="cell-keep"><x-transfer-status :status="$transfer->status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-muted">{{ __('Aucun transfert.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $transfers->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">{{ __('Choisissez un transfert pour voir le dossier.') }}</p>
            @else
                @php
                    $licence = $selected->athlete->currentLicence;
                    $licenceStatus = $licence?->currentStatus();
                @endphp
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-extrabold">{{ $selected->athlete->full_name }}</h2>
                    <x-transfer-status :status="$selected->status" />
                </div>
                <div class="mt-5 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 sm:gap-3 text-center">
                    @foreach ([$selected->fromClub, $selected->toClub] as $club)
                        <div class="grid justify-items-center gap-2 rounded-2xl border border-line p-3 sm:p-4">
                            <x-club-badge :$club />
                            <p><span class="block font-bold">{{ $club->name }}</span><span class="block text-sm text-muted">{{ $club->city }} · {{ $club->region->name }}</span></p>
                        </div>
                        @if ($loop->first) <x-icon name="chevron" class="text-brand" /> @endif
                    @endforeach
                </div>
                <h3 class="eyebrow mt-5">{{ __('Contrôles') }}</h3>
                <ul class="mt-2 divide-y divide-line border-y border-line text-sm">
                    @foreach ([
                        [__('Licence de la saison'), $licenceStatus === App\Enums\LicenceStatus::Validated, $licence ? trim($licenceStatus->label().' · '.$licence->number, ' ·') : __('Aucune licence')],
                        [__('Accord du club d’origine'), $selected->requested_by_club, $selected->requested_by_club ? __('Il a fait la demande') : __('À vérifier : demande faite par la fédération')],
                        [__('Accord du club d’arrivée'), $selected->club_accepted_at !== null, match (true) {
                            $selected->club_accepted_at !== null => __('Accepté le :date', ['date' => $selected->club_accepted_at->format(__('d/m/Y'))]),
                            $selected->refused_by_club => __('Il a refusé'),
                            $selected->status === TransferStatus::AwaitingClub => __('En attente de sa réponse'),
                            default => __('Non enregistré'),
                        }],
                    ] as [$label, $ok, $detail])
                        <li class="flex items-center gap-3 py-2.5">
                            <span @class(['grid size-8 shrink-0 place-items-center rounded-full', 'bg-brand-soft text-brand' => $ok, 'bg-warm text-warm-ink' => ! $ok])><x-icon :name="$ok ? 'check' : 'alert'" class="size-4!" /></span>
                            <span><span class="block font-bold">{{ $label }}</span><span class="text-muted">{{ $detail }}</span></span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-sm text-muted">{{ __('Demandé le :date:choice', ['date' => $selected->created_at->format(__('d/m/Y')), 'choice' => $selected->decided_at ? __(', décision le :date', ['date' => $selected->decided_at->format(__('d/m/Y'))]) : '']) }}</p>
                @if ($selected->refusal_reason)
                    <p class="mt-4 rounded-xl bg-rose p-4 text-sm"><strong>{{ __('Refusé par :choice :', ['choice' => $selected->refused_by_club ? $selected->toClub->name : __('la fédération')]) }}</strong> {{ $selected->refusal_reason }}</p>
                @endif
                @error('status') <p class="mt-4 text-sm font-medium text-flag-red" role="alert">{{ $message }}</p> @enderror
                @if ($selected->status === TransferStatus::AwaitingClub && ! $canAccept)
                    <p class="mt-4 rounded-xl bg-sky p-4 text-sm text-sky-ink">{{ __(':to_club doit d\'abord accepter. La fédération pourra ensuite valider.', ['to_club' => $selected->toClub->name]) }}</p>
                @elseif ($selected->status === TransferStatus::Pending && ! $canApprove)
                    <p class="mt-4 rounded-xl bg-warm p-4 text-sm text-warm-ink">{{ __('Le club d\'arrivée a accepté. La fédération doit maintenant valider.') }}</p>
                @endif
                @if ($canRefuse)
                    <div class="mt-6 grid gap-3" wire:key="actions-{{ $selected->id }}-{{ $selected->status->value }}">
                        @if ($canAccept)
                            <button type="button" wire:click="accept" wire:loading.attr="disabled" class="btn btn-primary"><x-icon name="check" />{{ __('Accepter cet athlète') }}</button>
                        @elseif ($canApprove)
                            <button type="button" wire:click="approve" wire:loading.attr="disabled" class="btn btn-primary"><x-icon name="check" />{{ __('Valider le transfert') }}</button>
                        @endif
                        <form wire:submit="refuse" class="grid gap-3 border-t border-line pt-4">
                            <x-field name="reason" :label="__('Motif du refus')" maxlength="500" />
                            <button class="btn btn-danger" wire:loading.attr="disabled"><x-icon name="close" />{{ __('Refuser et annuler') }}</button>
                        </form>
                    </div>
                @endif
            @endif
        </x-panel>
    </div>
</div>
