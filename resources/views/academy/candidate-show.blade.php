@php($missing = $candidate->missing())
<div class="max-w-3xl space-y-6">
    @assets @vite('resources/js/app.js') @endassets
    <x-page-header :title="$entry->person_name" :subtitle="__($candidate->examGrade->grade->name).' · '.$event->title.' · '.$event->dates">
        <a href="{{ route('dan.show', $event) }}" class="btn btn-light">{{ __('Retour au passage') }}</a>
    </x-page-header>
    <x-status />
    <x-form-errors name="entries" />
    <section class="card">
        <p class="flex flex-wrap gap-2"><x-entry-status :status="$entry->status" /><x-badge :tone="$missing->isEmpty() ? 'green' : 'red'">{{ $missing->isEmpty() ? __('Dossier complet') : ($missing->count() > 1 ? __(':count pièces manquent', ['count' => $missing->count()]) : __('1 pièce manque')) }}</x-badge></p>
        @if ($entry->withdrawal_reason) <p class="mt-3 rounded-xl bg-rose p-4 text-sm text-rose-ink">{{ __('Motif : :reason', ['reason' => $entry->withdrawal_reason]) }}</p> @endif
        <x-details class="mt-5" :rows="[__('Club') => $entry->club->name, __('Grade actuel') => __($entry->athlete->grade->name), __('Depuis le') => $candidate->graded_on->isoFormat(__('D MMMM YYYY')), __('Épreuves') => $candidate->examGrade->trials()->pluck('name')->implode(', ')]" />
        @if ($entry->status === App\Enums\EntryStatus::Unpaid)
            <p class="mt-5 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Frais à payer par le club avant la date limite.') }} @can('manage-entries') <a href="{{ route('events.show', [$event, 'payer' => 'club-'.$entry->club_id]) }}" class="link">{{ __('Payer') }}</a> @endcan</p> @endif
    </section>
    @if ($candidate->examGrade->published_at && $candidate->outcome())
        <section class="card" aria-labelledby="results-title">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 id="results-title" class="text-lg font-extrabold">{{ __('Résultats') }}</h2><x-exam-outcome :outcome="$candidate->outcome()" /></div>
            <x-details class="mt-4" :rows="$candidate->examGrade->trials()->mapWithKeys(fn ($trial) => [$trial->name => $candidate->results->firstWhere('exam_item_id', $trial->id)?->result->label()])->all()" />
            @if ($candidate->diploma) <a href="{{ route('diplomas.show', $candidate->diploma) }}" target="_blank" class="btn btn-primary mt-5"><x-icon name="medal" />{{ __('Voir le diplôme') }}</a> @endif
        </section>
    @endif
    @if ($candidate->videos->isNotEmpty())
        <section class="card" aria-labelledby="videos-title">
            <h2 id="videos-title" class="text-lg font-extrabold">{{ __('Vidéos') }}</h2>
            <ul class="mt-2 divide-y divide-line">@foreach ($candidate->videos as $video) <li class="py-3"><a href="{{ route('dan.video', $video) }}" class="flex items-center gap-2 font-semibold hover:underline"><x-icon name="video" />{{ $video->trial?->name ?? __('Toutes les épreuves') }}</a></li> @endforeach</ul>
        </section>
    @endif
    <section class="card" aria-labelledby="documents-title">
        <h2 id="documents-title" class="text-lg font-extrabold">{{ __('Pièces du dossier') }}</h2>
        <p class="text-sm text-muted">{{ $candidate->isOpen() ? __('PDF, JPG ou PNG, :size Mo au plus, jusqu’au :date inclus. Seuls le candidat, son club, le staff technique et la fédération les voient.', ['size' => intdiv(App\Services\Academy\CandidateFileService::MAX_BYTES, 1024 * 1024), 'date' => $event->entry_deadline->isoFormat(__('D MMMM YYYY'))]) : __('Ce dossier ne se modifie plus.') }}</p>
        <ul class="mt-2 divide-y divide-line">
            @forelse ($candidate->examGrade->documents() as $item)
                @php($document = $candidate->documents->firstWhere('exam_item_id', $item->id))
                <li wire:key="{{ $item->id }}" class="grid gap-3 py-4">
                    <div class="flex flex-wrap items-center gap-3"><p class="mr-auto font-bold">{{ $item->name }}</p>
                        @if ($document) <a href="{{ route('dan.document', $document) }}" target="_blank" class="link text-sm" aria-label="{{ __('Voir la pièce : :name', ['name' => $item->name]) }}">{{ __('Voir la pièce') }}</a><x-badge tone="green">{{ __('Déposée') }}</x-badge>
                        @else <x-badge tone="red">{{ __('Manquante') }}</x-badge> @endif</div>
                    @if ($mine && $candidate->isOpen())
                        <form wire:ignore class="grid gap-3" x-on:submit.prevent="send()" x-data="videoUpload(@js(['start' => route('dan.uploads.store', [$candidate, $item]), 'append' => route('dan.uploads.append', 'UPLOAD'), 'token' => csrf_token(), 'failure' => __('L’envoi a échoué. Recommencez : il reprendra où il s’est arrêté.')]))">
                            <div class="flex flex-wrap gap-3"><input type="file" accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png" aria-label="{{ __('Fichier : :name', ['name' => $item->name]) }}" x-on:change="choose($el.files[0])" x-bind:disabled="busy" required class="input h-auto! min-w-0 flex-1 basis-56 py-2.5!">
                                <button class="btn {{ $document ? 'btn-light' : 'btn-primary' }} max-sm:flex-1" x-bind:disabled="busy">{{ $document ? __('Remplacer') : __('Déposer') }}</button></div>
                            <x-upload-progress />
                        </form>
                    @endif
                </li>
            @empty <li class="py-4 text-muted">{{ __('Aucune pièce demandée.') }}</li>
            @endforelse
        </ul>
    </section>
    @if ($decides && in_array($entry->status, [App\Enums\EntryStatus::Pending, App\Enums\EntryStatus::Validated], true) && $candidate->results->isEmpty())
        <section class="card grid gap-4" aria-labelledby="decision-title">
            <h2 id="decision-title" class="text-lg font-extrabold">{{ __('Décision') }}</h2>
            @if ($entry->status === App\Enums\EntryStatus::Pending)
                @if ($missing->isEmpty()) <div><button type="button" wire:click="approve" class="btn btn-primary max-sm:w-full">{{ __('Valider le dossier') }}</button></div>
                @else <p class="text-sm text-muted">{{ __('Le dossier pourra être validé quand toutes les pièces seront déposées.') }}</p> @endif
            @endif
            <form wire:submit="refuse" wire:confirm="{{ __('Refuser ce dossier ? Le club et le candidat reçoivent le motif.') }}" class="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end"><x-field name="reason" :label="__('Motif du refus')" maxlength="500" required /><button class="btn btn-danger">{{ __('Refuser') }}</button></form>
        </section>
    @endif
    @if ($mine && $event->acceptsEntries() && $candidate->results->isEmpty() && $entry->status !== App\Enums\EntryStatus::Withdrawn)
        <button type="button" wire:click="withdraw" wire:confirm="{{ __('Retirer cette candidature ?') }}" class="btn btn-danger">{{ __('Retirer la candidature') }}</button> @endif
</div>
