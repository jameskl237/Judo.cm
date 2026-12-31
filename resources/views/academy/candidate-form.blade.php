<div class="max-w-3xl space-y-6">
    <x-page-header :title="__('Inscrire un candidat')" :subtitle="$event->title.' · '.$event->dates" />
    @if (! $event->acceptsEntries())
        <p class="card">{{ __('Les inscriptions sont fermées.') }} <a href="{{ route('dan.show', $event) }}" class="link">{{ __('Retour au passage') }}</a></p>
    @else
        <form wire:submit="submit" class="space-y-6">
            @if ($clubs->isNotEmpty())
                <div class="card"><x-select name="club_id" :label="__('Club')" wire:model.live="club_id"><option value="">{{ __('Choisir…') }}</option>
                    @foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }}</option> @endforeach</x-select></div>
            @endif
            <fieldset class="card"><legend class="sr-only">{{ __('Athlète') }}</legend>
                <h2 class="text-lg font-extrabold" aria-hidden="true">{{ __('Athlète') }}</h2>
                <p class="mb-2 text-sm text-muted">{{ __('Le DAN visé est celui qui suit son grade actuel.') }}</p>
                <x-form-errors name="athlete_id" class="mb-3" />
                <ul class="divide-y divide-line">
                    @forelse ($choices as ['athlete' => $athlete, 'exam' => $exam, 'problem' => $problem, 'candidate' => $candidate])
                        @php($entered = $candidate && $candidate->entry->status !== App\Enums\EntryStatus::Withdrawn)
                        <li wire:key="{{ $athlete->id }}"><label class="flex flex-wrap items-center gap-3 py-3">
                            @if ($entered || $problem) <span class="size-5"></span> @else <input type="radio" name="athlete" wire:model="athlete_id" value="{{ $athlete->id }}" class="size-5 accent-brand"> @endif
                            <span @class(['flex min-w-44 flex-1 items-center gap-3', 'opacity-50' => $problem && ! $entered])><x-athlete-photo :$athlete /><span><span class="block font-bold">{{ $athlete->full_name }}</span><span class="block text-sm text-muted">{{ __($athlete->grade->name) }}{{ $exam ? ' → '.__($exam->grade->name) : '' }}</span></span></span>
                            @if ($entered) <a href="{{ route('dan.candidate', $candidate) }}" class="link text-sm">{{ __('Voir le dossier') }}</a>
                            @elseif ($problem) <span class="text-sm text-rose-ink">{{ Str::ucfirst($problem) }}</span> @endif</label></li>
                    @empty <li class="py-4 text-muted">{{ $clubs->isNotEmpty() && ! $club_id ? __('Choisissez d’abord un club.') : __('Aucun athlète à inscrire.') }}</li>
                    @endforelse
                </ul></fieldset>
            <div class="card grid gap-5">
                <x-field name="graded_on" type="date" :max="today()->toDateString()" :label="__('Date d’obtention du grade actuel')" :hint="__('Le staff technique la vérifie avec le justificatif.')" required />
                <x-checkbox name="video_consent">{{ __('Le candidat, et ses parents s’il est mineur, acceptent d’être filmés et que les vidéos du passage soient diffusées.') }}</x-checkbox>
                @if ($event->entry_fee) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Frais : :fee. Le club les paie depuis la page de l’événement, avant la date limite.', ['fee' => $event->entry_fee_label]) }}</p> @endif
                <div class="flex justify-between gap-3"><a href="{{ route('dan.show', $event) }}" class="btn btn-light">{{ __('Annuler') }}</a><button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Inscrire') }}</button></div>
            </div>
        </form>
    @endif
</div>
