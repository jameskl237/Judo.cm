@component('layouts.public', ['title' => __('Vérifier un diplôme')])
    @php($valid = $diploma && $diploma->revoked_at === null)
    <article @class(['mx-auto max-w-xl overflow-hidden rounded-3xl border-2 bg-surface', 'border-brand' => $valid, 'border-flag-red' => ! $valid])>
        <header @class(['p-5', 'bg-brand-soft text-brand-dark' => $valid, 'bg-rose text-flag-red' => ! $valid])>
            <h1 class="text-2xl font-extrabold">{{ $valid ? __('Diplôme authentique') : ($diploma ? __('Diplôme retiré') : __('Diplôme non reconnu')) }}</h1>
            <p class="mt-1 text-sm">{{ __('Vérifié le :date', ['date' => now('Africa/Douala')->format(__('d/m/Y à H:i'))]) }}</p>
        </header>
        @if ($valid)
            @php($entry = $diploma->candidate->entry)
            <x-details class="p-5 text-base!" :rows="[__('Titulaire') => $entry->person_name, __('Grade') => __($diploma->grade->name), __('Numéro') => $diploma->number, __('Passage') => $entry->event->title, __('Lieu') => $entry->event->place, __('Dates') => $entry->event->dates, __('Club') => $entry->club->name]" />
        @elseif ($diploma) <p class="p-5">{{ __('La fédération a retiré le diplôme N° :number. Il n’est plus valable.', ['number' => $diploma->number]) }}</p>
        @else <p class="p-5">{{ __('Ce diplôme n’a pas été délivré par la fédération, ou l’adresse a été modifiée.') }}</p> @endif
    </article>
@endcomponent
