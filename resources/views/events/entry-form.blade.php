<div class="max-w-4xl space-y-6">
    <x-page-header :title="__('Engager')" :subtitle="$event->title.' · '.$event->dates" />
    @if (! $event->acceptsEntries())
        <p class="card">{{ __('Les engagements de cet événement sont fermés.') }} <a href="{{ route('events.show', $event) }}" class="link">{{ __('Retour à l’événement') }}</a></p>
    @else
        <form wire:submit="submit" class="space-y-6">
            <x-form-errors name="entries" />
            @if ($event->type === App\Enums\EventType::DanExam) <p class="card">{{ __('Les candidats s’inscrivent avec leur dossier.') }} <a href="{{ route('dan.show', $event) }}" class="link">{{ __('Ouvrir le passage de DAN') }}</a></p> @endif
            @if ($clubs->count() !== 1)
                <div class="card"><x-select name="club_id" :label="__('Club')" wire:model.live="club_id"><option value="">{{ __('Choisir…') }}</option>
                    @foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }}</option> @endforeach
                </x-select></div>
            @endif
            @if ($athletes)
                <section class="card">
                    <h2 class="text-lg font-extrabold">{{ __('Athlètes') }}</h2>
                    <p class="mb-2 text-sm text-muted">{{ $byCategory ? __('Choisissez une catégorie pour chaque athlète à engager.') : __('Cochez les athlètes à engager.') }}</p>
                    <ul class="divide-y divide-line">
                        @forelse ($athletes as ['athlete' => $athlete, 'categories' => $categories, 'problem' => $problem, 'entry' => $entry])
                            <li wire:key="{{ $athlete->id }}" class="flex flex-wrap items-center gap-3 py-3">
                                <div @class(['flex min-w-52 flex-1 items-center gap-3', 'opacity-50' => $problem && ! $entry])><x-athlete-photo :$athlete />
                                    <div><p class="font-bold">{{ $athlete->full_name }}</p><p class="text-sm text-muted">{{ __($athlete->grade->name) }}{{ $athlete->weightCategory ? ' '.__('· :weight_category sur sa fiche', ['weight_category' => $athlete->weightCategory->label]) : '' }}</p></div></div>
                                @if ($entry) <x-entry-status :status="$entry->status" />
                                @elseif ($problem)
                                    <p class="text-sm text-rose-ink">{{ Str::ucfirst($problem) }}@if (str_contains($problem, 'licence')) · <a href="{{ $athlete->currentLicence ? route('licences', ['licence' => $athlete->currentLicence->id]) : route('licences.create', ['athlete' => $athlete->id]) }}" class="link">{{ $athlete->currentLicence ? __('Voir la licence') : __('Demander une licence') }}</a>@endif</p>
                                @elseif (! $byCategory)
                                    <input type="checkbox" wire:model="choices.{{ $athlete->id }}" aria-label="{{ __('Engager :full_name', ['full_name' => $athlete->full_name]) }}" class="size-5 accent-brand">
                                @else
                                    <select wire:model="choices.{{ $athlete->id }}" aria-label="{{ __('Catégorie de :full_name', ['full_name' => $athlete->full_name]) }}" class="input w-full sm:w-64"><option value="">{{ __('Ne pas engager') }}</option>
                                        @foreach ($categories as $category) <option value="{{ $category->id }}">{{ $category->label }}</option> @endforeach
                                    </select>
                                @endif
                            </li>
                        @empty
                            <li class="py-6 text-muted">{{ __('Ce club n’a aucun athlète.') }}</li>
                        @endforelse
                    </ul>
                </section>
            @endif
            @if ($people)
                <section class="card space-y-3">
                    <h2 class="text-lg font-extrabold">{{ __('Coachs et arbitres') }}</h2>
                    @forelse ($people as $licence)
                        <x-checkbox name="staff" value="{{ $licence->id }}" wire:key="{{ $licence->id }}"><strong>{{ $licence->user->full_name }}</strong> · {{ $licence->function->label() }}</x-checkbox>
                    @empty
                        <p class="text-muted">{{ __('Aucun coach ni arbitre du club n’a de licence valide à engager.') }}</p>
                    @endforelse
                </section>
            @endif
            @if ($club_id)
                <div class="card space-y-5">
                    <x-checkbox name="video_consent">{{ __('Le club confirme que les personnes engagées, et les parents des mineurs, acceptent d’être filmés et que les vidéos de l’événement soient diffusées.') }}</x-checkbox>
                    @if ($event->entry_fee) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Frais : :entry_fee_label. Vous payez à l’étape suivante, en une fois. La fédération reçoit les engagements après le paiement, à faire avant la date limite.', ['entry_fee_label' => $event->entry_fee_label]) }}</p> @endif
                    <div class="flex justify-between gap-3"><a href="{{ route('events.show', $event) }}" class="btn btn-light">{{ __('Annuler') }}</a><button class="btn btn-primary" wire:loading.attr="disabled">{{ $event->entry_fee ? __('Enregistrer les engagements') : __('Envoyer les engagements') }}</button></div>
                </div>
            @endif
        </form>
    @endif
</div>
