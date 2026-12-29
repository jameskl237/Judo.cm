@props(['draw'])
{{-- Poules, tableau, repêchages et classement final d'un tirage (maquette « Tableau de tirage »). --}}
@php
    use App\Enums\ContestPhase;
    use App\Models\Contest;
    $seeds = $draw->seeds();
    $rounds = $draw->rounds();
    $pools = $draw->contests->where('phase', ContestPhase::Pool)->groupBy('pool')->sortKeys();
    $last = $draw->contests->whereIn('phase', [ContestPhase::Repechage, ContestPhase::Bronze])->sortBy([['position', 'asc'], ['phase.value', 'desc']]);
    $first = $rounds->keys()->first();
    $champion = app(App\Services\Competition\ProgressService::class)->champion($draw);
    $standing = app(App\Services\Competition\ResultsService::class)->standing($draw);
@endphp
<div {{ $attributes->class('space-y-8') }}>
    @if ($pools->isNotEmpty())
        <div @class(['grid gap-6', 'lg:grid-cols-2' => $pools->count() > 1])>
            @foreach ($pools as $name => $contests)
                <section>
                    <h3 class="eyebrow mb-3">{{ $pools->count() > 1 ? __('Poule :name', ['name' => $name]) : __('Poule unique') }} · {{ $contests->count() }} {{ $contests->count() > 1 ? __('combats') : __('combat') }}</h3>
                    <div @class(['grid gap-3', 'sm:grid-cols-2 xl:grid-cols-3' => $pools->count() === 1])>
                        @foreach ($contests->sortBy('number') as $contest) <x-draw-contest :$contest :$seeds /> @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
    @if ($rounds->isNotEmpty())
        <section>
            <div class="overflow-x-auto pb-2" tabindex="0" role="group" aria-label="{{ __('Tableau, à faire défiler') }}">
                <div class="flex w-max min-w-full gap-8">
                    @foreach ($rounds as $round => $contests)
                        <div class="flex w-64 shrink-0 flex-col">
                            <h3 class="eyebrow mb-2">{{ Contest::roundName($round) }}</h3>
                            <ol class="grid flex-1 auto-rows-fr">
                                @foreach ($contests->sortBy('position') as $contest)
                                    <li class="relative flex items-center py-1.5">
                                        @if ($round !== $first) <i class="absolute top-1/2 right-full w-4 border-t-2 border-line" aria-hidden="true"></i> @endif
                                        <x-draw-contest :$contest :$seeds />
                                        @if ($round !== 2) <i @class(['absolute left-full h-1/2 w-4 border-r-2 border-line', 'top-1/2 border-t-2' => $contest->position % 2, 'bottom-1/2 border-b-2' => $contest->position % 2 === 0]) aria-hidden="true"></i> @endif
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endforeach
                    <div class="flex w-64 shrink-0 flex-col">
                        <h3 class="eyebrow mb-2">{{ __('Vainqueur') }}</h3>
                        <div class="relative flex flex-1 items-center py-1.5"><i class="absolute top-1/2 right-full w-8 border-t-2 border-line" aria-hidden="true"></i><x-champion :entry="$champion" /></div>
                    </div>
                </div>
            </div>
        </section>
    @else
        <x-champion :entry="$champion" class="max-w-sm" />
    @endif
    @if ($last->isNotEmpty())
        <section class="border-t-2 border-ink pt-4">
            <h3 class="text-lg font-extrabold">{{ $last->contains('phase', ContestPhase::Repechage) ? __('Repêchage et médailles de bronze') : __('Médailles de bronze') }}</h3>
            <p class="mt-1 mb-4 text-sm text-muted">{{ match (true) {
                $last->contains('phase', ContestPhase::Repechage) => __('Les perdants des quarts de chaque moitié se rencontrent ; le vainqueur affronte le demi-finaliste battu de l’autre moitié.'),
                $last->contains(fn ($contest) => ! $contest->isBye()) => __('Le perdant du quart de chaque moitié affronte le demi-finaliste battu de l’autre moitié.'),
                default => __('Un demi-finaliste battu reçoit une médaille de bronze sans autre combat.'),
            } }}</p>
            @php($repechage = $last->contains('phase', ContestPhase::Repechage))
            <div @class(['grid gap-x-8 gap-y-6', 'xl:grid-cols-2' => ! $repechage])>
                @foreach ($last->groupBy('position') as $half)
                    <div @class(['grid items-center gap-3', $repechage ? 'lg:grid-cols-3' : 'sm:grid-cols-2'])>
                        @foreach ($half as $contest)
                            <x-draw-contest :$contest :$seeds named />
                            @if ($contest->phase === ContestPhase::Bronze) <x-champion :entry="$contest->victor()" bronze :label="$contest->isBye() ? __('Bronze sans combat') : null" /> @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    @if ($standing['places'])
        <section class="border-t-2 border-ink pt-4">
            <h3 class="text-lg font-extrabold">{{ __('Classement final') }}</h3>
            @unless ($standing['complete']) <p class="mt-1 text-sm text-muted">{{ __('Combats terminés : :done sur :total', ['done' => $standing['done'], 'total' => $standing['total']]) }}</p> @endunless
            <x-podium :places="$standing['places']" class="mt-2 max-w-xl" />
        </section>
    @endif
</div>
