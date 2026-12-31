<div wire:poll.15s.visible>
    @if ($featured)
        @php(['contest' => $contest, 'state' => $state, 'event' => $event, 'live' => $live] = $featured)
        <a wire:key="flash-{{ $contest->id }}-{{ $live ? 'live' : 'done' }}-{{ $state['sequence'] }}" wire:ignore class="flash" href="#direct" x-data="live(@js(['state' => $state, 'contest' => $contest->id, 'channel' => "tatami.{$event->id}.{$contest->tatami}", 'url' => route('scoreboard.state', $contest)]))">
            <span class="live {{ $live ? '' : 'fini' }}">{{ $live ? __('En direct') : __('Dernier résultat') }}</span>
            <span><b>{{ $contest->white->person_name }} · {{ $contest->blue->person_name }}</b><small>{{ __('Tatami :tatami', ['tatami' => $contest->tatami]) }}, {{ $contest->stage() }}, {{ $contest->draw->category->label }}</small></span>
            <b class="k" x-text="clock"></b></a>
    @elseif ($next)
        <a class="flash" href="{{ route('calendar.show', $next) }}"><span class="live fini">{{ __('Prochaine compétition') }}</span><span><b>{{ $next->title }}</b><small>{{ $next->dates }}, {{ $next->city }}</small></span></a>
    @endif
</div>
