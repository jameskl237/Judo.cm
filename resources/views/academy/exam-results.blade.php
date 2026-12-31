<div class="max-w-4xl space-y-6">
    <x-page-header :title="__('Résultats du passage')" :subtitle="$event->title.' · '.$event->dates"><a href="{{ route('dan.show', $event) }}" class="btn btn-light">{{ __('Retour au passage') }}</a></x-page-header>
    <x-status />
    <x-form-errors name="results" />
    <p class="text-sm text-muted">{{ $event->hasStarted() ? __('Chaque appui est enregistré. Un candidat est admis s’il réussit toutes ses épreuves.') : __('Les résultats se saisissent à partir du jour du passage.') }}</p>
    @forelse ($grades as $exam)
        @php($waiting = $exam->candidates->filter(fn ($candidate) => $candidate->outcome() === null)->count())
        <section wire:key="{{ $exam->id }}" class="card" aria-labelledby="exam-{{ $exam->id }}">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 id="exam-{{ $exam->id }}" class="text-lg font-extrabold">{{ __($exam->grade->name) }} · {{ $exam->candidates->count() }}</h2>
                @if ($exam->published_at) <x-badge tone="green">{{ __('Admis publiés') }}</x-badge> @endif</div>
            <ul class="mt-2 divide-y divide-line">
                @forelse ($exam->candidates as $candidate)
                    <li wire:key="{{ $candidate->id }}" class="grid gap-3 py-4">
                        <div class="flex flex-wrap items-center gap-3"><x-athlete-photo :athlete="$candidate->entry->athlete" />
                            <div class="min-w-36 flex-1"><p class="font-bold">{{ $candidate->entry->person_name }}</p><p class="text-sm text-muted">{{ $candidate->entry->club->name }}</p></div><x-exam-outcome :outcome="$candidate->outcome()" /></div>
                        @foreach ($exam->trials() as $trial)
                            @php($current = $candidate->results->firstWhere('exam_item_id', $trial->id)?->result)
                            <div wire:key="{{ $candidate->id }}-{{ $trial->id }}" role="group" aria-label="{{ $candidate->entry->person_name }} · {{ $trial->name }}" class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-sm font-semibold">{{ $trial->name }}</span>
                                @if ($exam->published_at || ! $event->hasStarted()) <span class="text-sm text-muted">{{ $current?->label() ?? '—' }}</span>
                                @else <div class="flex gap-2 max-sm:w-full">
                                    @foreach (App\Enums\TrialResult::cases() as $result)
                                        <button type="button" wire:click="mark('{{ $candidate->id }}', '{{ $trial->id }}', '{{ $result->value }}')" aria-pressed="{{ $current === $result ? 'true' : 'false' }}"
                                            @class(['btn btn-light px-3! py-2! text-sm! max-sm:flex-1', 'aria-pressed:border-brand aria-pressed:bg-brand-soft aria-pressed:text-brand-dark' => $result === App\Enums\TrialResult::Passed, 'aria-pressed:border-rose-ink aria-pressed:bg-rose aria-pressed:text-rose-ink' => $result === App\Enums\TrialResult::Failed, 'aria-pressed:border-muted aria-pressed:bg-soft' => $result === App\Enums\TrialResult::Absent])>{{ $result->label() }}</button>
                                    @endforeach</div> @endif
                            </div>
                        @endforeach
                    </li>
                @empty <li class="py-4 text-muted">{{ __('Aucun candidat validé pour ce DAN.') }}</li>
                @endforelse
            </ul>
            @if ($exam->published_at)
                <div class="flex flex-wrap gap-3">@if ($exam->candidates->contains(fn ($candidate) => $candidate->diploma !== null)) <a href="{{ route('diplomas.all', $exam) }}" target="_blank" class="btn btn-primary"><x-icon name="download" />{{ __('Diplômes à imprimer') }}</a> @endif
                    <button type="button" wire:click="unpublish('{{ $exam->id }}')" wire:confirm="{{ __('Retirer cette liste du site pour corriger un résultat ? Les diplômes ne seront plus valables et les athlètes reprendront leur ancien grade.') }}" class="btn btn-danger">{{ __('Retirer la liste pour corriger') }}</button></div>
            @elseif ($event->hasStarted() && $exam->candidates->isNotEmpty())
                @if ($waiting) <p class="text-sm text-muted">{{ $waiting > 1 ? __('Encore :count candidats sans résultat complet.', ['count' => $waiting]) : __('Encore 1 candidat sans résultat complet.') }}</p>
                @else <button type="button" wire:click="publish('{{ $exam->id }}')" wire:confirm="{{ __('Publier les admis au :grade ? Leur grade change, leur diplôme est créé, et les candidats et leurs clubs sont prévenus.', ['grade' => __($exam->grade->name)]) }}" class="btn btn-primary">{{ __('Publier la liste des admis') }}</button> @endif
            @endif
        </section>
    @empty <p class="card text-muted">{{ __('Le staff technique n’a pas encore ouvert de DAN pour ce passage.') }}</p>
    @endforelse
</div>
