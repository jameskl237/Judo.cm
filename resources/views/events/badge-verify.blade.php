@component('layouts.public', ['title' => 'Vérifier un badge'])
    @php($valid = $badge && $badge->problem === null)
    <article @class(['mx-auto max-w-xl overflow-hidden rounded-3xl border-2 bg-white', 'border-brand' => $valid, 'border-flag-red' => ! $valid])>
        <header @class(['p-5', 'bg-brand-soft text-brand-dark' => $valid, 'bg-red-50 text-flag-red' => ! $valid])>
            <p class="text-2xl font-extrabold">{{ $valid ? 'Badge valide' : ($badge ? 'Badge non valide' : 'Badge non reconnu') }}</p>
            @if ($badge?->problem) <p class="font-semibold">{{ $badge->problem }}</p> @endif
            <p class="mt-1 text-sm">Vérifié le {{ now('Africa/Douala')->format('d/m/Y à H:i') }}</p>
        </header>
        @if ($badge)
            <p class="{{ $badge->kind->color() }} py-2 text-center text-lg font-extrabold tracking-widest uppercase">{{ $badge->kind->label() }}</p>
            <div class="flex flex-wrap items-start gap-5 p-5">
                <x-athlete-photo :athlete="$badge->person" public size="size-20 text-2xl" />
                <x-details class="min-w-0 flex-1 text-base!" :rows="array_filter([
                    'Titulaire' => $badge->person->full_name, 'Fonction' => $badge->detail, 'Structure' => $badge->structure,
                    'Événement' => $badge->event->title, 'Lieu' => $badge->event->place, 'Dates' => $badge->event->dates,
                ])" />
            </div>
        @else
            <p class="p-5">Ce badge n’a pas été délivré par la fédération, ou il a été retiré.</p>
        @endif
    </article>
@endcomponent
