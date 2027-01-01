<div class="space-y-6">
    <a href="{{ route('judokas') }}" class="link">{{ __('← Tous les judokas') }}</a>
    <x-status />
    <x-form-errors name="follow" />
    <section class="card">
        <div class="flex flex-wrap items-center gap-4 sm:gap-5">
            <x-athlete-photo :$athlete public size="size-16 text-xl sm:size-24 sm:text-3xl" />
            <div class="min-w-0 flex-1 basis-40">
                <h1 class="text-2xl font-extrabold sm:text-3xl">{{ $athlete->full_name }}</h1>
                <p class="mt-1 text-muted">{{ $athlete->club->name }} · {{ $athlete->club->region->name }}</p>
            </div>
            @if ($following) <button type="button" wire:key="unfollow" wire:click="unfollow" wire:loading.attr="disabled" aria-label="{{ __('Ne plus suivre ce judoka') }}" title="{{ __('Ne plus suivre ce judoka') }}" class="btn btn-light max-sm:w-full"><x-icon name="check" />{{ __('Judoka suivi') }}</button>
            @else <button type="button" wire:key="follow" wire:click="follow" wire:loading.attr="disabled" class="btn btn-primary max-sm:w-full"><x-icon name="bell" />{{ __('Suivre ce judoka') }}</button> @endif
        </div>
        <dl class="mt-6 grid gap-5 border-t border-line pt-6 sm:grid-cols-3">
            @foreach ([
                __('Grade') => __(':grade · ceinture :lower', ['grade' => __($athlete->grade->name), 'lower' => Str::lower(__($athlete->grade->belt))]),
                __('Catégorie d\'âge') => __($ageCategory?->name),
                __('Catégorie de poids') => $athlete->weightCategory ? $athlete->sex->label().' '.$athlete->weightCategory->label : $athlete->sex->label(),
            ] as $label => $value)
                <div><dt class="eyebrow">{{ $label }}</dt><dd class="mt-1 font-semibold">{{ $value ?? '—' }}</dd></div>
            @endforeach
        </dl>
    </section>
    @if ($rankings->isNotEmpty())
        <section class="card" aria-labelledby="ranking-title">
            <h2 id="ranking-title" class="text-xl font-extrabold">{{ __('Classement national') }}</h2>
            <ul class="mt-2 divide-y divide-line">
                @foreach ($rankings as ['category' => $category, 'rank' => $rank, 'points' => $points])
                    <li class="flex items-center gap-3 py-3"><strong class="text-2xl font-extrabold tabular-nums">{{ __('N° :rank', ['rank' => $rank]) }}</strong>
                        <a href="{{ route('rankings', ['categorie' => $category->id]) }}" class="min-w-0 flex-1 font-semibold hover:underline">{{ __($category->ageCategory->name) }} · {{ $category->sex->label() }} {{ $category->label }}</a>
                        <span class="shrink-0 text-muted">{{ $points }} {{ __('points') }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
    <section class="card" aria-labelledby="record-title">
        <h2 id="record-title" class="text-xl font-extrabold">{{ __('Palmarès') }}</h2>
        @if ($competitions->isEmpty())
            <p class="mt-2 text-muted">{{ __('Aucun résultat enregistré pour le moment.') }}</p>
        @else
            <dl class="mt-4 grid grid-cols-3 gap-3 text-center">
                @foreach ([1 => __('Or'), 2 => __('Argent'), 3 => __('Bronze')] as $medal => $name)
                    <div class="flex flex-col-reverse rounded-xl bg-paper px-2 py-3"><dt class="text-sm text-muted">{{ $name }}</dt><dd class="text-2xl font-extrabold tabular-nums">{{ $medals[$medal] }}</dd></div>
                @endforeach
            </dl>
            <ol class="mt-4 divide-y divide-line">
                @foreach ($competitions as ['event' => $event, 'draw' => $draw, 'entry' => $entry, 'place' => $place, 'complete' => $complete])
                    <li class="flex items-center gap-3 py-3">
                        <x-place :$place />
                        <span class="min-w-0 flex-1 leading-tight"><a href="{{ route('calendar.results', $event) }}#c-{{ $draw->event_category_id }}" class="font-bold hover:underline">{{ $event->title }}</a>
                            <span class="mt-0.5 block text-sm text-muted">{{ $draw->category->label }} · {{ $event->dates }} · {{ $entry->club->name }}</span></span>
                        @if ($place === null) <x-badge :tone="$complete ? 'gray' : 'yellow'">{{ $complete ? __('Non classé') : __('En cours') }}</x-badge> @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
    @if ($statistics['contests'])
        <section class="card" aria-labelledby="statistics-title">
            <h2 id="statistics-title" class="text-xl font-extrabold">{{ __('Statistiques') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Combats disputés : :count', ['count' => $statistics['contests']]) }}</p>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-center sm:grid-cols-4">
                @foreach (['wins' => __('Victoires'), 'losses' => __('Défaites'), 'ippons' => __('Gagnés par ippon'), 'penalties' => __('Pénalités reçues')] as $key => $name)
                    <div class="flex flex-col-reverse justify-end rounded-xl bg-paper px-2 py-3"><dt class="text-sm text-muted">{{ $name }}</dt><dd class="text-2xl font-extrabold tabular-nums">{{ $statistics[$key] }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endif
    @if ($contests->isNotEmpty())
        <section class="card" aria-labelledby="contests-title">
            <h2 id="contests-title" class="text-xl font-extrabold">{{ __('Derniers combats') }}</h2>
            <ol class="mt-2 divide-y divide-line">
                @foreach ($contests as ['contest' => $contest, 'opponent' => $opponent, 'won' => $won])
                    <li class="py-3">
                        <p class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"><span class="min-w-0">{{ __('contre') }} <a href="{{ route('judokas.show', $opponent->athlete_id) }}" class="font-bold hover:underline">{{ $opponent->person_name }}</a> <span class="text-sm text-muted">{{ $opponent->club->name }}</span></span>
                            <x-badge :tone="$won ? 'green' : 'gray'">{{ $won === null ? __('Aucun vainqueur') : ($won ? __('Victoire') : __('Défaite')).' · '.$contest->win_reason->label() }}</x-badge></p>
                        <p class="mt-0.5 text-sm text-muted">{{ $contest->finished_at->timezone('Africa/Douala')->format(__('d/m/Y')) }} · {{ $contest->draw->event->title }} · {{ $contest->stage() }}
                            @if ($contest->publicVideo) · <a href="{{ route('videos.show', $contest->publicVideo) }}" class="link" aria-label="{{ __('Voir la vidéo : :white contre :blue', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name]) }}">{{ __('Voir la vidéo') }}</a> @endif</p>
                    </li>
                @endforeach
            </ol>
            @if ($hasVideos) <a href="{{ route('videos', ['athlete' => $athlete->id]) }}" class="btn btn-light mt-4"><x-icon name="video" />{{ __('Toutes ses vidéos') }}</a> @endif
        </section>
    @endif
</div>
