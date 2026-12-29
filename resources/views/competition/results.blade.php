@php($sides = ['white' => [__('Blanc'), 'bg-white'], 'blue' => [__('Bleu'), 'bg-blue-800']])
<div class="space-y-6" wire:poll.15s>
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ route('calendar.show', $event) }}" class="link">← {{ $event->title }}</a>
    <x-page-header :title="__('Résultats')" :subtitle="$event->title.' · '.$event->dates">
        @if ($categories->isNotEmpty()) <a href="{{ route('calendar.draws', $event) }}" class="btn btn-light"><x-icon name="grid" />{{ __('Tirages') }}</a> @endif
        @if ($started && $categories->contains('complete', true)) <a href="{{ route('calendar.results.print', $event) }}" target="_blank" class="btn btn-light"><x-icon name="download" />{{ __('Palmarès officiel (PDF)') }}</a> @endif
    </x-page-header>
    @if (! $started)
        <p class="card text-muted">{{ __('Aucun combat n’a encore été appelé. Les résultats s’afficheront ici en direct.') }}</p>
    @else
        @if ($live->isNotEmpty())
            <section aria-labelledby="live-title">
                <h2 id="live-title" class="mb-3 flex items-center gap-2 text-xl font-extrabold"><i class="size-2.5 rounded-full bg-flag-red motion-safe:animate-pulse" aria-hidden="true"></i>{{ __('En direct') }}</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($live as ['contest' => $contest, 'state' => $state])
                        <article wire:key="live-{{ $contest->id }}-{{ $state['sequence'] }}" wire:ignore class="card" x-data="live(@js(['state' => $state, 'contest' => $contest->id, 'channel' => "tatami.{$event->id}.{$contest->tatami}", 'url' => route('scoreboard.state', $contest)]))">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 text-sm text-muted"><strong class="block text-base text-ink">{{ __('Tatami :tatami', ['tatami' => $contest->tatami]) }}</strong>{{ $contest->draw->category->label }} · {{ $contest->stage() }}</p>
                                <p class="shrink-0 text-right"><strong class="block text-2xl leading-none font-extrabold tabular-nums" role="timer" x-text="clock"></strong>
                                    <span class="text-xs font-semibold text-muted" x-text="state.end ? @js(__('Fin du combat')) : state.awaiting ? @js(__('Hantei')) : state.osaekomi ? @js(__('Osaekomi')) + ' ' + hold : state.golden ? @js(__('Golden score')) : !state.started ? @js(__('Appelé')) : state.running ? @js(__('En cours')) : @js(__('Arrêté'))"></span></p>
                            </div>
                            <div class="mt-4 grid grid-cols-[minmax(0,1fr)_repeat(4,2.5rem)] items-center gap-y-1 text-center tabular-nums">
                                <span></span>@foreach ([__('Ippon'), __('Waza-ari'), __('Yuko'), __('Shido')] as $name) <span class="text-[.65rem] leading-tight font-semibold text-muted">{{ $name }}</span> @endforeach
                                @foreach ($sides as $side => [$color, $tone])
                                    <p class="flex min-w-0 items-center gap-2 py-1 text-left" x-bind:class="state.end?.winner === '{{ $side }}' && 'text-brand-dark'"><i class="size-3 shrink-0 rounded-sm border border-muted/60 {{ $tone }}" aria-hidden="true"></i><span class="sr-only">{{ $color }} : </span>
                                        <span class="min-w-0 leading-tight"><span class="block font-bold">{{ $contest->$side->person_name }}</span><span class="block text-xs text-muted">{{ $contest->$side->club->name }}</span></span></p>
                                    @foreach (['ippon', 'waza_ari', 'yuko', 'shido'] as $score) <b class="text-xl" x-text="state.{{ $side }}.{{ $score }}">{{ $state[$side][$score] }}</b> @endforeach
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
        <section aria-labelledby="podiums-title">
            <h2 id="podiums-title" class="mb-3 text-xl font-extrabold">{{ __('Podiums') }}</h2>
            <div class="grid items-start gap-4 md:grid-cols-2">
                @foreach ($categories as ['draw' => $draw, 'places' => $places, 'done' => $done, 'total' => $total, 'complete' => $complete])
                    <article wire:key="{{ $draw->id }}" id="c-{{ $draw->event_category_id }}" class="card scroll-mt-4">
                        <div class="flex items-start justify-between gap-3"><h3 class="font-extrabold">{{ $draw->category->label }}</h3>
                            <x-badge :tone="$complete ? 'green' : ($done ? 'yellow' : 'gray')">{{ $complete ? __('Terminée') : ($done ? __('En cours') : __('À venir')) }}</x-badge></div>
                        @if ($places) <x-podium :$places class="mt-2" /> @endif
                        @unless ($complete) <p class="mt-2 text-sm text-muted">{{ __('Combats terminés : :done sur :total', ['done' => $done, 'total' => $total]) }}</p> @endunless
                        <a href="{{ route('calendar.draws', ['event' => $event, 'categorie' => $draw->event_category_id]) }}" class="link mt-3 inline-block text-sm" aria-label="{{ __('Voir le tableau, :category', ['category' => $draw->category->label]) }}">{{ __('Voir le tableau') }}</a>
                        @if ($complete) <a href="{{ route('calendar.results.print', ['event' => $event, 'categories' => [$draw->event_category_id]]) }}" target="_blank" class="link mt-3 ml-4 inline-block text-sm" aria-label="{{ __('Imprimer les résultats, :category', ['category' => $draw->category->label]) }}">{{ __('Imprimer les résultats') }}</a> @endif
                    </article>
                @endforeach
            </div>
        </section>
        @if ($latest->isNotEmpty())
            <section class="card">
                <h2 class="text-xl font-extrabold">{{ __('Derniers résultats') }}</h2>
                <ol class="mt-2 divide-y divide-line">
                    @foreach ($latest as $contest)
                        <li wire:key="last-{{ $contest->id }}" class="py-3">
                            <p class="flex justify-between gap-3 text-sm text-muted"><span>{{ $contest->draw->category->label }} · {{ $contest->stage() }}</span><span class="shrink-0 tabular-nums">{{ $contest->finished_at->timezone('Africa/Douala')->format('H:i') }}</span></p>
                            @foreach ($sides as $side => [$color, $tone])
                                @php($won = $contest->winner_entry_id === $contest->$side->id)
                                <p class="mt-1 flex items-center gap-2"><i class="size-3 shrink-0 rounded-sm border border-muted/60 {{ $tone }}" aria-hidden="true"></i><span class="sr-only">{{ $color }} : </span>
                                    <span @class(['min-w-0', 'font-bold' => $won, 'text-muted' => ! $won])>{{ $contest->$side->person_name }} <span class="text-sm font-normal text-muted">{{ $contest->$side->club->name }}</span></span>
                                    @if ($won) <span class="ml-auto shrink-0 rounded bg-black px-1.5 py-0.5 text-xs font-bold text-white uppercase"><span class="sr-only">{{ __('Vainqueur :') }} </span>{{ $contest->win_reason->label() }}</span> @endif</p>
                            @endforeach
                            @unless ($contest->winner_entry_id) <p class="mt-1 text-sm font-semibold">{{ __('Aucun vainqueur') }}</p> @endunless
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    @endif
</div>
