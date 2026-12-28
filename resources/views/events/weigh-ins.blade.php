@php
    use App\Enums\{EntryStatus, WeighInDecision};
    $kg = fn (float $weight) => number_format($weight, 2, ',', ' ').' kg';
    $tone = fn (WeighInDecision $decision) => match ($decision) { WeighInDecision::Compliant => 'green', WeighInDecision::MovedUp, WeighInDecision::MovedDown => 'yellow', WeighInDecision::Refused => 'red' };
@endphp
<div class="space-y-6">
    <x-page-header title="Pesée" :subtitle="$event->title.' · '.$event->dates" />
    <x-status />
    @if (! $open) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">La pesée ouvre à la clôture des engagements, ou la veille de l’événement. Elle ferme à la fin de l’événement.</p> @endif
    <div class="grid items-start gap-5 xl:grid-cols-[1fr_25rem]">
        <section class="card min-w-0">
            <div class="mb-4 flex flex-wrap gap-3"><x-search placeholder="Nom, prénom…" label="Rechercher un athlète à peser" />
                <select wire:model.live="category" aria-label="Filtrer par catégorie" class="input w-auto max-w-full"><option value="">Toutes les catégories</option>
                    @foreach ($event->categories as $option) <option value="{{ $option->id }}">{{ $option->label }}</option> @endforeach
                </select></div>
            <x-tabs :current="$state" :options="['' => ['Tous', $counts['']], 'attente' => ['À peser', $counts['attente']], 'faite' => ['Pesés', $counts['faite']], 'frais' => ['Supplément à payer', $counts['frais']]]" label="Filtrer par état" />
            @if ($counts['frais']) <p wire:poll.15s class="mb-2 text-sm text-muted">« Supplément à payer » disparaît dès que le club a payé.</p> @endif
            <ul class="divide-y divide-line">
                @forelse ($entries as $entry)
                    <li wire:key="{{ $entry->id }}" @class(['row-selected' => $selectedId === $entry->id])>
                        <button type="button" wire:click="select('{{ $entry->id }}')" class="flex w-full items-center gap-3 px-2 py-3 text-left hover:opacity-75"><x-athlete-photo :athlete="$entry->athlete" />
                            <span class="min-w-0 flex-1"><span class="block font-bold">{{ $entry->person_name }}</span><span class="block text-sm text-muted">{{ $entry->category->label }} · {{ $entry->club->name }}</span></span>
                            @if ($entry->status === EntryStatus::AwaitingPayment) <x-entry-status :status="$entry->status" /> @elseif ($entry->weighIn) <x-badge :tone="$tone($entry->weighIn->decision)">{{ $entry->weighIn->decision->label() }}</x-badge> @else <x-badge>À peser</x-badge> @endif
                        </button></li>
                @empty
                    <li class="py-8 text-center text-muted">Aucun athlète. Seuls les engagements validés arrivent ici.</li>
                @endforelse
            </ul>
            <div class="mt-4">{{ $entries->links() }}</div>
        </section>
        <x-panel :selected="$selected?->id">
            @if (! $selected)
                <p class="text-muted">Choisissez un athlète pour saisir son poids.</p>
            @else
                <div class="flex items-center gap-4"><x-athlete-photo :athlete="$selected->athlete" size="size-16 text-xl" />
                    <div><h2 class="text-xl font-extrabold">{{ $selected->person_name }}</h2><p class="text-sm text-muted">{{ $selected->club->name }}</p></div></div>
                <p class="mt-4 rounded-xl bg-paper px-4 py-3 text-center text-lg font-extrabold">{{ ($selected->enteredCategory ?? $selected->category)->label }}<span class="block text-sm font-medium text-muted">{{ ($selected->enteredCategory ?? $selected->category)->range() }}</span></p>
                @if ($selected->status === EntryStatus::AwaitingPayment) <p class="mt-3 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">Le club doit payer {{ number_format($selected->weighIns->first()->fee_amount, 0, ',', ' ') }} FCFA. L’athlète passera alors en {{ $selected->weighIns->first()->category?->label }}.</p> @endif
                @if ($open)
                    <form wire:submit="record" wire:key="weigh-{{ $selected->id }}" class="mt-5 space-y-4">
                        <x-field name="weight" label="Poids mesuré (kg)" inputmode="decimal" autocomplete="off" placeholder="72,5" wire:model.live.debounce.400ms="weight" required class="text-xl! font-bold" />
                        @if (! $deciding) <button class="btn btn-primary w-full" wire:loading.attr="disabled">Enregistrer la pesée</button> @endif
                    </form>
                    <x-form-errors name="decision" class="mt-4" />
                    @if ($deciding)
                        <div class="mt-4 grid gap-3">
                            @if (! $accepted)
                                <p class="text-sm text-muted">Cette compétition n’accepte ni surclassement ni sous-classement.</p>
                            @elseif (! $target)
                                <p class="text-sm text-muted">Aucune catégorie ouverte ne correspond à ce poids.</p>
                            @else
                                <button type="button" wire:click="change" wire:loading.attr="disabled" class="btn btn-light">Passer en {{ $target->label }} · {{ $fee ? number_format($fee, 0, ',', ' ').' FCFA' : 'frais déjà payés' }}</button>
                            @endif
                            <button type="button" wire:click="refuse" wire:confirm="Refuser {{ $selected->person_name }} pour cet événement ?" class="btn btn-danger">Refuser l’athlète</button>
                        </div>
                    @endif
                @endif
                @if ($selected->weighIns->isNotEmpty())
                    <h3 class="eyebrow mt-6 mb-2">Pesées enregistrées</h3>
                    <ul class="divide-y divide-line border-y border-line text-sm">
                        @foreach ($selected->weighIns as $weighIn)
                            <li class="py-2.5"><div class="flex items-center justify-between gap-3"><strong>{{ $kg($weighIn->weight_kg) }}</strong><x-badge :tone="$tone($weighIn->decision)">{{ $weighIn->decision->label() }}</x-badge></div>
                                <p class="text-muted">{{ $weighIn->category?->label }}{{ $weighIn->fee_amount ? ' · '.number_format($weighIn->fee_amount, 0, ',', ' ').' FCFA '.($weighIn->paid_at ? 'payés' : 'non payés') : '' }} · {{ $weighIn->created_at->timezone('Africa/Douala')->format('d/m H:i') }} · {{ $weighIn->weighedBy->full_name }}</p></li>
                        @endforeach
                    </ul>
                    @if ($open) <p class="mt-3 text-sm text-muted">Une nouvelle pesée corrige la précédente, qui reste visible.</p> @endif
                @endif
            @endif
        </x-panel>
    </div>
</div>
