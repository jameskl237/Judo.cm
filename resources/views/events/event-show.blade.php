@php
    use App\Enums\{EntryStatus, EventStatus};
    $running = $event->status === EventStatus::Published && ! $event->isOver();
    $editable = $federal && $event->status !== EventStatus::Cancelled && ! $event->isOver();
@endphp
<div class="space-y-6">
    <x-page-header :title="$event->title" :subtitle="$event->dates.' · '.$event->place">
        @if ($editable) <a href="{{ route('events.edit', $event) }}" class="btn btn-light">Modifier</a> @endif
        @if ($editable && $event->status === EventStatus::Draft) <button type="button" wire:click="publish" wire:loading.attr="disabled" class="btn btn-primary"><x-icon name="check" />Publier l’événement</button> @endif
        @if ($event->acceptsEntries()) <a href="{{ route('events.enter', $event) }}" class="btn btn-primary"><x-icon name="plus" />Engager</a> @endif
    </x-page-header>
    <x-status />
    <x-form-errors name="status" />
    <x-form-errors name="entries" />
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_23rem]">
        <section class="card min-w-0">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-extrabold">{{ $federal ? 'Engagements reçus' : 'Mes engagements' }}</h2>
                @if ($federal && $running && $counts['pending'])
                    <button type="button" wire:click="approve" wire:loading.attr="disabled" x-bind:disabled="! $wire.selected.length" class="btn btn-primary"><x-icon name="check" /><span>Valider la sélection (<span x-text="$wire.selected.length">{{ count($selected) }}</span>)</span></button>
                @endif
            </div>
            <x-tabs :current="$status" :options="['' => ['Tous', $counts->sum()], ...collect(EntryStatus::cases())
                ->filter(fn ($s) => $counts[$s->value] || $status === $s->value || in_array($s, [EntryStatus::Pending, EntryStatus::Validated], true))->mapWithKeys(fn ($s) => [$s->value => [$s->label(), $counts[$s->value]]])]" />
            @foreach ($unpaid as $due)
                @php($key = 'club-'.$due->club_id)
                <div wire:key="{{ $key }}" class="mb-3 grid gap-3 rounded-xl bg-paper p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm"><strong>{{ $federal ? $due->club->name.' · ' : '' }}{{ $due->total }} {{ $due->total > 1 ? 'engagements' : 'engagement' }} à payer · {{ number_format($due->amount, 0, ',', ' ') }} FCFA</strong><br>{{ $event->acceptsEntries() ? 'À payer avant le '.$event->entry_deadline->format('d/m/Y').' inclus.' : 'La date limite est passée : ils ne seront pas validés.' }}</p>
                        @if ($event->acceptsEntries() && $paying !== $key) <button type="button" wire:click="askPayment('{{ $key }}')" class="btn btn-primary px-3! py-2! text-sm!">Payer</button> @endif
                    </div>
                    @if ($event->acceptsEntries() && $paying === $key)
                        <x-form-errors name="payment" />
                        <x-online-payment :amount="$due->amount" :payment="$attempts[$due->club_id]->payment ?? null" :$simulated />
                    @endif
                </div>
            @endforeach
            @if ($event->categories->isNotEmpty())
                <select wire:model.live="category" aria-label="Filtrer par catégorie" class="input mb-3 w-auto max-w-full"><option value="">Toutes les catégories</option>
                    @foreach ($event->categories as $option) <option value="{{ $option->id }}">{{ $option->label }}</option> @endforeach
                </select>
            @endif
            <ul class="divide-y divide-line">
                @forelse ($entries as $entry)
                    <li wire:key="{{ $entry->id }}" class="py-3">
                        <div class="flex flex-wrap items-center gap-3">
                            @if ($federal && $running && $entry->status === EntryStatus::Pending)
                                <input type="checkbox" wire:model="selected" value="{{ $entry->id }}" aria-label="Sélectionner {{ $entry->person_name }}" class="size-5 accent-brand">
                            @endif
                            <x-avatar :initials="($entry->athlete ?? $entry->user)->initials" />
                            <div class="min-w-40 flex-1"><p class="font-bold">{{ $entry->person_name }}</p>
                                <p class="text-sm text-muted">{{ $entry->category?->label ?? $entry->function->label() }} · {{ $entry->club->name }}{{ $entry->paid_at ? ' · Payé' : '' }}</p>
                                @if ($entry->withdrawal_reason) <p class="text-sm text-rose-ink">Motif : {{ $entry->withdrawal_reason }}</p> @endif
                            </div>
                            <x-entry-status :status="$entry->status" />
                            @if (in_array($entry->status, [EntryStatus::Unpaid, EntryStatus::Pending, EntryStatus::Validated], true))
                                @if ($federal && $running && $entry->status !== EntryStatus::Unpaid)
                                    <button type="button" wire:click="askRefusal('{{ $entry->id }}')" class="btn btn-danger px-3! py-2! text-sm!">Refuser</button>
                                @elseif (! $federal && $event->acceptsEntries())
                                    <button type="button" wire:click="withdraw('{{ $entry->id }}')" wire:confirm="Retirer {{ $entry->person_name }} de cet événement ?{{ $entry->paid_at ? ' Les frais payés ne sont pas remboursés automatiquement.' : '' }}" class="btn btn-danger px-3! py-2! text-sm!">Retirer</button>
                                @endif
                            @endif
                        </div>
                        @if ($entry->status === EntryStatus::AwaitingPayment && $entry->weighIn)
                            <div wire:key="fee-{{ $entry->id }}" class="mt-3 grid gap-3 rounded-xl bg-paper p-4">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p class="text-sm"><strong>{{ $entry->weighIn->decision->label() }} en {{ $entry->weighIn->category?->label }}</strong><br>{{ number_format($entry->weighIn->fee_amount, 0, ',', ' ') }} FCFA à payer avant la compétition.</p>
                                    @if ($running && $paying !== $entry->id) <button type="button" wire:click="askPayment('{{ $entry->id }}')" class="btn btn-primary px-3! py-2! text-sm!">Payer</button> @endif
                                </div>
                                @if ($running && $paying === $entry->id)
                                    <x-form-errors name="payment" />
                                    <x-online-payment :amount="$entry->weighIn->fee_amount" :payment="$entry->weighIn->payment" :$simulated />
                                @endif
                            </div>
                        @endif
                        @if ($entry->weighIn?->payment?->receipt_url) <a href="{{ $entry->weighIn->payment->receipt_url }}" target="_blank" class="link mt-2 inline-block text-sm">Reçu des frais</a> @endif
                        @if ($refusing === $entry->id)
                            <form wire:submit="refuse" class="mt-3 grid gap-3 rounded-xl bg-paper p-4 sm:grid-cols-[1fr_auto] sm:items-end">
                                <x-field name="reason" label="Motif du refus" maxlength="500" required /><button class="btn btn-danger">Confirmer le refus</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-8 text-center text-muted">Aucun engagement.</li>
                @endforelse
            </ul>
            <div class="mt-4">{{ $entries->links() }}</div>
        </section>
        <aside class="card">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-extrabold">{{ $event->type->label() }}</h2><x-event-status :$event /></div>
            @if ($event->cancellation_reason) <p class="mt-4 rounded-xl bg-rose p-4 text-sm"><strong>Motif de l’annulation :</strong> {{ $event->cancellation_reason }}</p> @endif
            <x-details class="mt-4" :rows="[
                'Région' => $event->region->name,
                'Date limite' => $event->entry_deadline?->format('d/m/Y') ?? 'Sans engagement',
                'Frais d’engagement' => $event->entry_fee_label,
                ...($collected ? ['Frais payés' => number_format($collected, 0, ',', ' ').' FCFA'] : []),
                'Grade minimum' => $event->minGrade?->name ?? 'Aucun',
                'Liste des engagés' => $event->entries_published_at ? 'Publiée le '.$event->entries_published_at->timezone('Africa/Douala')->format('d/m/Y') : 'Non publiée',
                ...($weighIn || $event->categories->isNotEmpty() ? ['Surclassement et sous-classement' => $event->category_change] : []),
            ]" />
            @if ($canDecideChanges && $editable && $event->categories->isNotEmpty())
                <form wire:submit="saveCategoryChange" class="mt-4 grid gap-3 rounded-xl bg-paper p-4">
                    <x-checkbox name="change_accepted" wire:model.live="change_accepted">Accepter un athlète hors de sa catégorie, contre des frais</x-checkbox>
                    @error('accepted') <p class="text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                    @if ($change_accepted) <x-field name="change_fee" label="Frais par athlète (FCFA)" inputmode="numeric" />
                        @error('fee') <p class="text-sm font-medium text-flag-red">{{ $message }}</p> @enderror @endif
                    <button class="btn btn-light" wire:loading.attr="disabled">Enregistrer la décision</button>
                </form>
            @endif
            @if ($event->description) <p class="mt-4 text-sm whitespace-pre-line">{{ $event->description }}</p> @endif
            @if ($byCategory->isNotEmpty())
                <h3 class="eyebrow mt-6 mb-2">Engagés par catégorie</h3>
                <p class="mb-3 flex gap-4 text-sm text-muted"><span class="flex items-center gap-2"><i class="size-3 rounded bg-brand"></i>Validés</span><span class="flex items-center gap-2"><i class="size-3 rounded bg-flag-yellow"></i>À valider</span></p>
                @php($max = $byCategory->max(fn ($rows) => $rows->sum('total')))
                @foreach ($event->categories->filter(fn ($category) => $byCategory->has($category->id)) as $category)
                    @php($rows = $byCategory[$category->id])
                    <div class="mb-2.5"><p class="flex justify-between text-sm"><span>{{ $category->label }}</span><strong>{{ $rows->sum('total') }}</strong></p>
                        <div class="mt-1 flex h-2 overflow-hidden rounded-full bg-soft" aria-hidden="true">
                            <span class="bg-brand" style="width: {{ 100 * $rows->where('status', 'validated')->sum('total') / $max }}%"></span><span class="bg-flag-yellow" style="width: {{ 100 * $rows->where('status', 'pending')->sum('total') / $max }}%"></span>
                        </div></div>
                @endforeach
            @endif
            <div class="mt-6 grid gap-3">
                @if ($federal && $running && ! $event->entries_published_at && $athletesValidated)
                    <button type="button" wire:click="publishList" wire:confirm="Rendre publique la liste des athlètes validés ?" class="btn btn-primary">Publier la liste des engagés</button>
                @endif
                @foreach ($receipts as $receipt) @if ($receipt->payment?->receipt_url) <a href="{{ $receipt->payment->receipt_url }}" target="_blank" class="btn btn-light">Reçu {{ $receipt->payment->receipt_number }}</a> @endif @endforeach
                @if ($counts->sum()) <button type="button" wire:click="export" class="btn btn-light"><x-icon name="download" />Exporter (Excel)</button> @endif
                @if ($federal) <a href="{{ route('events.staff', $event) }}" class="btn btn-light"><x-icon name="users" />Désignations ({{ $event->designations_count }})</a> @endif
                @if ($federal && $event->published_at) <a href="{{ route('events.badges', $event) }}" class="btn btn-light"><x-icon name="card" />Accréditations</a> @endif
                @if ($federal && $weighIn) <a href="{{ route('events.weigh-ins', $event) }}" class="btn btn-light">Pesée</a> @endif
                @if ($federal && $weighIn) <a href="{{ route('events.draws', $event) }}" class="btn btn-light"><x-icon name="grid" />Tirages</a> @endif
                @if ($federal && $weighIn) <a href="{{ route('events.contests', $event) }}" class="btn btn-light">Combats</a> @endif
                @if ($event->published_at) <a href="{{ route('calendar.show', $event) }}" class="btn btn-light">Page publique</a> @endif
                @if ($editable)
                    <button type="button" wire:click="askCancel" class="btn btn-danger">Annuler l’événement</button>
                    @if ($cancelling)
                        <form wire:submit="cancel" class="grid gap-3 rounded-xl bg-paper p-4"><x-field name="reason" label="Motif, envoyé aux clubs engagés" maxlength="500" required /><button class="btn btn-danger">Confirmer l’annulation</button></form>
                    @endif
                @endif
            </div>
        </aside>
    </div>
</div>
