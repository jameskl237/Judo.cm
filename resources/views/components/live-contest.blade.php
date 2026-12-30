@props(['event', 'contest', 'state', 'delay' => 0])
{{-- Score d'un combat, suivi par resources/js/live.js : page des résultats et direct vidéo. --}}
@php($sides = ['white' => [__('Blanc'), 'bg-white'], 'blue' => [__('Bleu'), 'bg-blue-800']])
<article wire:ignore {{ $attributes->class('card') }} x-data="live(@js(['state' => $state, 'contest' => $contest->id, 'channel' => "tatami.{$event->id}.{$contest->tatami}", 'delay' => $delay * 1000, 'url' => route('scoreboard.state', [$contest, ...($delay ? ['retard' => $delay] : [])])]))">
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
