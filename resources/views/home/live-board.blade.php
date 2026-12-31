<div wire:poll.15s.visible>
    @if ($featured)
        @php(['contest' => $contest, 'state' => $state, 'event' => $event, 'live' => $live] = $featured)
        <div wire:key="board-{{ $contest->id }}-{{ $live ? 'live' : 'done' }}-{{ $state['sequence'] }}" wire:ignore x-data="live(@js(['state' => $state, 'contest' => $contest->id, 'channel' => "tatami.{$event->id}.{$contest->tatami}", 'url' => route('scoreboard.state', $contest)]))">
            @foreach (['white' => ['w', __('Judogi blanc')], 'blue' => ['b', __('Judogi bleu')]] as $side => [$tone, $judogi])
                <div class="cb {{ $tone }}">
                    <div class="who"><strong>{{ $contest->$side->club->region->code }}</strong><div><a href="{{ route('judokas.show', $contest->$side->athlete_id) }}">{{ $contest->$side->person_name }}</a><small>{{ $judogi }}, {{ $contest->$side->club->name }}, {{ $contest->$side->club->region->name }}</small></div></div>
                    <div class="pts">
                        @foreach (['ippon' => __('Ippon'), 'waza_ari' => __('Waza-ari'), 'yuko' => __('Yuko')] as $score => $name)
                            <div><b x-text="state.{{ $side }}.{{ $score }}">{{ $state[$side][$score] }}</b>{{ $name }}</div>
                        @endforeach
                        <div><span class="sh" aria-hidden="true">@for ($n = 1; $n <= $state['shido_limit']; $n++) <i x-bind:class="state.{{ $side }}.shido >= {{ $n }} && 'on'"></i>@endfor</span>{{ __('Shido') }}<span class="sr-only"> : <span x-text="state.{{ $side }}.shido">{{ $state[$side]['shido'] }}</span></span></div>
                    </div>
                </div>
            @endforeach
            <div class="clk">
                <span><em>{{ __('Tatami :tatami', ['tatami' => $contest->tatami]) }}</em><br>{{ $contest->draw->category->label }}</span>
                <b role="timer" x-text="clock">&nbsp;</b>
                <span>{{ $live ? __('En direct') : __('Dernier résultat') }}<br>{{ $live ? $contest->stage() : ($contest->victor() ? __('Vainqueur : :name', ['name' => $contest->victor()->person_name]) : __('Aucun vainqueur')) }}</span>
            </div>
        </div>
        <p class="suite"><span>{{ $event->title }}</span><a class="btn" href="{{ route('calendar.results', $event) }}">{{ __('Tous les résultats') }}</a><a class="btn rouge" href="{{ route('live') }}">{{ __('Voir le direct') }}</a></p>
    @else
        <div class="vide">
            <h2>{{ __('Aucun combat en ce moment') }}</h2>
            <p>{{ $next ? __('Prochaine compétition : :title, :dates, à :city.', ['title' => $next->title, 'dates' => $next->dates, 'city' => $next->city]) : __('Le tableau s’allumera ici dès le premier combat appelé.') }}</p>
            <a class="btn" href="{{ $next ? route('calendar.show', $next) : route('calendar') }}">{{ $next ? __('Voir la compétition') : __('Voir le calendrier') }}</a>
        </div>
    @endif
</div>
