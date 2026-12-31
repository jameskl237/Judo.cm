<div class="space-y-6">
    <a href="{{ route('calendar') }}" class="link">{{ __('← Calendrier') }}</a>
    <section class="card">
        <x-event-status :$event />
        <h1 class="mt-3 text-2xl font-extrabold sm:text-3xl">{{ $event->title }}</h1>
        <p class="mt-1 text-muted">{{ $event->type->label() }} · {{ $event->dates }}</p>
        @if ($event->cancellation_reason) <p class="mt-4 rounded-xl bg-rose p-4 text-sm"><strong>{{ __('Motif de l’annulation :') }}</strong> {{ $event->cancellation_reason }}</p> @endif
        <x-details class="mt-6" :rows="[
            __('Lieu') => $event->place, __('Région') => $event->region->name,
            __('Date limite d’engagement') => $event->entry_deadline?->isoFormat(__('D MMMM YYYY')) ?? __('Sans engagement'),
            ...($event->entry_deadline ? [__('Frais d’engagement') => $event->entry_fee_label] : []),
            __('Grade minimum') => ($event->minGrade ? __($event->minGrade->name) : null) ?? __('Aucun'),
            ...($event->categories->isNotEmpty() ? [__('Surclassement et sous-classement') => $event->category_change] : []),
        ]" />
        @if ($filmed) <a href="{{ route('calendar.live', $event) }}" class="btn btn-primary mt-5"><x-icon name="video" />{{ __('Regarder le direct') }}</a> @endif
        @if ($hasResults) <a href="{{ route('calendar.results', $event) }}" class="btn btn-primary mt-5"><x-icon name="medal" />{{ $event->isOver() ? __('Résultats') : __('Résultats en direct') }}</a> @endif
        @if ($hasDraws) <a href="{{ route('calendar.draws', $event) }}" @class(['btn mt-5', 'btn-primary' => ! $hasResults, 'btn-light' => $hasResults])><x-icon name="grid" />{{ __('Voir les tirages') }}</a> @endif
        @if ($hasOrder) <a href="{{ route('calendar.order', $event) }}" class="btn btn-light mt-5"><x-icon name="clock" />{{ __('Ordre de passage') }}</a> @endif
        @if ($hasVideos) <a href="{{ route('videos', ['competition' => $event->id]) }}" class="btn btn-light mt-5"><x-icon name="video" />{{ __('Vidéos des combats') }}</a> @endif
        @if ($hasResults) @can('broadcast', $event) <a href="{{ route('events.videos.add', $event) }}" class="btn btn-light mt-5"><x-icon name="plus" />{{ __('Ajouter une vidéo') }}</a> @endcan @endif
        @if ($event->description) <p class="mt-5 whitespace-pre-line">{{ $event->description }}</p> @endif
    </section>
    @if ($admitted->isNotEmpty())
        <section class="card">
            <h2 class="text-xl font-extrabold">{{ __('Admis') }}</h2>
            @foreach ($admitted as $exam)
                <h3 class="eyebrow mt-5 mb-1">{{ __($exam->grade->name) }} · {{ $exam->candidates->count() }}</h3>
                <ul class="divide-y divide-line">
                    @forelse ($exam->candidates as $candidate) <li class="flex flex-wrap justify-between gap-x-4 py-2.5"><a href="{{ route('judokas.show', $candidate->entry->athlete) }}" class="font-semibold hover:underline">{{ $candidate->entry->person_name }}</a><span class="text-muted">{{ $candidate->entry->club->name }}</span></li>
                    @empty <li class="py-2.5 text-muted">{{ __('Aucun admis.') }}</li> @endforelse
                </ul>
            @endforeach
        </section>
    @endif
    @if ($examVideos->isNotEmpty())
        <section class="card">
            <h2 class="text-xl font-extrabold">{{ __('Vidéos du passage') }}</h2>
            <ul class="mt-3 divide-y divide-line">@foreach ($examVideos as $video) <li class="py-3"><a href="{{ route('dan.video', $video) }}" class="flex items-center gap-2 font-semibold hover:underline"><x-icon name="video" />{{ $video->label }}</a></li> @endforeach</ul>
        </section>
    @endif
    @if ($exams->isNotEmpty())
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-xl font-extrabold">{{ __('DAN ouverts') }}</h2>
                @if ($event->acceptsEntries()) @can('view-exams') <a href="{{ route('dan.show', $event) }}" class="btn btn-primary">{{ __('S’inscrire') }}</a> @endcan @endif</div>
            @foreach ($exams as $exam) <h3 class="eyebrow mt-5 mb-2">{{ __($exam->grade->name) }}</h3><x-exam-conditions :$exam /> @endforeach
        </section>
    @endif
    @if ($event->categories->isNotEmpty())
        <section class="card">
            <h2 class="text-xl font-extrabold">{{ $event->entries_published_at ? __('Engagés par catégorie') : __('Catégories ouvertes') }}</h2>
            @if ($event->entries_published_at)
                @foreach ($event->categories->filter(fn ($category) => $entries->has($category->id)) as $category)
                    <h3 class="eyebrow mt-5 mb-1">{{ $category->label }} · {{ $entries[$category->id]->count() }}</h3>
                    <ul class="divide-y divide-line">
                        @foreach ($entries[$category->id] as $entry)
                            <li class="flex flex-wrap justify-between gap-x-4 py-2.5"><a href="{{ route('judokas.show', $entry->athlete) }}" class="font-semibold hover:underline">{{ $entry->person_name }}</a><span class="text-muted">{{ $entry->club->name }}</span></li>
                        @endforeach
                    </ul>
                @endforeach
            @else
                <ul class="mt-4 flex flex-wrap gap-2">@foreach ($event->categories as $category) <li class="rounded-full bg-soft px-3 py-1.5 text-sm font-semibold">{{ $category->label }}</li> @endforeach</ul>
            @endif
        </section>
    @elseif ($entries->isNotEmpty())
        <section class="card">
            <h2 class="text-xl font-extrabold">{{ __('Athlètes engagés · :count', ['count' => $entries->flatten()->count()]) }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($entries->flatten() as $entry)
                    <li class="flex flex-wrap justify-between gap-x-4 py-2.5"><a href="{{ route('judokas.show', $entry->athlete) }}" class="font-semibold hover:underline">{{ $entry->person_name }}</a><span class="text-muted">{{ $entry->club->name }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
