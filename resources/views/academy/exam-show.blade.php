<div class="max-w-4xl space-y-6">
    <x-page-header :title="$event->title" :subtitle="$event->dates.' · '.$event->place">
        @if ($event->acceptsEntries() && $grades->isNotEmpty() && (auth()->user()->can('manage-entries') || auth()->user()->can('own-athlete')))
            <a href="{{ route('dan.apply', $event) }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Inscrire un candidat') }}</a> @endif
    </x-page-header>
    <x-status />
    <x-form-errors name="grade" />
    <p class="text-sm text-muted">{{ $event->acceptsEntries() ? __('Inscriptions et pièces jusqu’au :date inclus.', ['date' => $event->entry_deadline->isoFormat(__('D MMMM YYYY'))]) : __('Les inscriptions sont fermées.') }} {{ __('Frais : :fee.', ['fee' => $event->entry_fee_label]) }}</p>
    <section class="card" aria-labelledby="dan-title">
        <h2 id="dan-title" class="text-lg font-extrabold">{{ __('DAN ouverts') }}</h2>
        @if ($grades->isEmpty()) <p class="mt-2 text-muted">{{ $editable ? __('Choisissez un premier DAN : les clubs pourront ensuite inscrire leurs candidats.') : __('Le staff technique n’a pas encore ouvert de DAN pour ce passage.') }}</p> @endif
        <ul class="divide-y divide-line">
            @foreach ($grades as $exam)
                <li wire:key="{{ $exam->id }}" class="py-4">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h3 class="font-extrabold">{{ __($exam->grade->name) }}</h3>
                        @if ($editable && $editing !== $exam->grade_id)
                            @if ($exam->candidates_count) <p class="text-sm text-muted">{{ __('Conditions fixées : un candidat a déjà un dossier.') }}</p>
                            @else <div class="flex gap-2"><button type="button" wire:click="edit('{{ $exam->grade_id }}')" class="btn btn-light px-3! py-2! text-sm!">{{ __('Modifier') }}</button>
                                <button type="button" wire:click="close('{{ $exam->id }}')" wire:confirm="{{ __('Retirer le :grade de ce passage ?', ['grade' => __($exam->grade->name)]) }}" class="btn btn-danger px-3! py-2! text-sm!">{{ __('Retirer') }}</button></div> @endif
                        @endif</div>
                    @unless ($editing === $exam->grade_id) <x-exam-conditions :$exam /> @endunless
                    @if ($editing === $exam->grade_id) @include('academy.exam-form') @endif
                </li>
            @endforeach
        </ul>
        @if ($editable && $closed->isNotEmpty())
            <div class="mt-4 border-t border-line pt-4">
                <p class="mb-2 text-sm font-semibold">{{ __('Ouvrir un DAN') }}</p>
                <div class="flex flex-wrap gap-2">@foreach ($closed as $grade) <button type="button" wire:click="edit('{{ $grade->id }}')" aria-pressed="{{ $editing === $grade->id ? 'true' : 'false' }}" class="btn btn-light px-3! py-2! text-sm! aria-pressed:border-brand">{{ __($grade->name) }}</button> @endforeach</div>
                @if ($closed->contains('id', $editing)) <div class="mt-4">@include('academy.exam-form')</div> @endif
            </div>
        @endif
    </section>
    <section class="card" aria-labelledby="candidates-title">
        <h2 id="candidates-title" class="text-lg font-extrabold">{{ __('Dossiers · :count', ['count' => $candidates->count()]) }}</h2>
        <ul class="mt-2 divide-y divide-line">
            @forelse ($candidates as $candidate)
                @php($missing = $candidate->missing()->count())
                <li wire:key="{{ $candidate->id }}" class="relative flex flex-wrap items-center gap-3 py-3">
                    <x-athlete-photo :athlete="$candidate->entry->athlete" />
                    <div class="min-w-40 flex-1"><a href="{{ route('dan.candidate', $candidate) }}" class="font-bold after:absolute after:inset-0">{{ $candidate->entry->person_name }}</a>
                        <p class="text-sm text-muted">{{ __($candidate->examGrade->grade->name) }} · {{ $candidate->entry->club->name }}</p></div>
                    @if ($candidate->entry->status !== App\Enums\EntryStatus::Withdrawn)
                        <x-badge :tone="$missing ? 'red' : 'green'">{{ match (true) { $missing > 1 => __(':count pièces manquent', ['count' => $missing]), $missing === 1 => __('1 pièce manque'), default => __('Dossier complet') } }}</x-badge> @endif
                    <x-entry-status :status="$candidate->entry->status" />
                </li>
            @empty <li class="py-4 text-muted">{{ __('Aucun dossier pour le moment.') }}</li>
            @endforelse
        </ul>
    </section>
</div>
