@props(['event', 'contest', 'state', 'delay'])
{{-- Tableau d'affichage posé sur l'image du direct (VID-04). Sa taille suit celle de l'image. --}}
<div wire:ignore {{ $attributes->class('pointer-events-none absolute bottom-[2.5cqw] left-[2.5cqw] w-[max(46cqw,13rem)] overflow-hidden rounded-[.4em] text-[clamp(.6rem,1.9cqw,1.9rem)] leading-tight font-bold text-white shadow-lg') }} data-score
    x-data="live(@js(['state' => $state, 'contest' => $contest->id, 'channel' => "tatami.{$event->id}.{$contest->tatami}", 'delay' => $delay * 1000, 'url' => route('scoreboard.state', [$contest, 'retard' => $delay])]))">
    <div class="flex items-center justify-between gap-[.6em] bg-black/85 px-[.7em] py-[.35em]">
        <span class="min-w-0 truncate font-semibold">{{ $contest->draw->category->weightLabel() }} · {{ $contest->stage() }}</span>
        <span class="shrink-0"><span class="mr-[.4em] text-flag-yellow" x-text="state.end ? '' : state.awaiting ? @js(__('Hantei')) : state.osaekomi ? @js(__('Osaekomi')) + ' ' + hold : state.golden ? @js(__('Golden score')) : ''"></span><b class="text-[1.25em] tabular-nums" role="timer" x-text="clock"></b></span>
    </div>
    @foreach (['white' => [__('Blanc'), 'bg-white/95 text-black'], 'blue' => [__('Bleu'), 'bg-[#0000a0]/95 text-white']] as $side => [$color, $tone])
        <div class="flex items-center gap-[.5em] px-[.7em] py-[.3em] {{ $tone }}">
            <span class="sr-only">{{ $color }} : </span><span class="min-w-0 flex-1 truncate uppercase">{{ $contest->$side->athlete->last_name }} {{ Str::substr($contest->$side->athlete->first_name, 0, 1) }}.</span>
            <template x-if="state.end?.winner === '{{ $side }}'"><span class="shrink-0 rounded-[.25em] bg-flag-yellow px-[.4em] text-[.8em] text-black uppercase" x-text="@js(collect(App\Enums\WinReason::cases())->mapWithKeys(fn ($reason) => [$reason->value => $reason->label()]))[state.end.reason]"></span></template>
            <span class="flex shrink-0 gap-[.15em]" role="img" x-bind:aria-label="state.{{ $side }}.shido + ' ' + @js(__('Shido'))"><template x-for="card in state.{{ $side }}.shido"><i class="h-[1em] w-[.65em] rounded-[.1em] border border-black/40 bg-[#ffe600]"></i></template><template x-if="state.{{ $side }}.hansoku_make"><i class="h-[1em] w-[.65em] rounded-[.1em] border border-black/40 bg-[#ff1a1a]"></i></template></span>
            @foreach (['ippon' => __('Ippon'), 'waza_ari' => __('Waza-ari'), 'yuko' => __('Yuko')] as $score => $name) <span class="w-[1em] shrink-0 text-center text-[1.2em] tabular-nums" title="{{ $name }}"><span class="sr-only">{{ $name }} </span><span x-text="state.{{ $side }}.{{ $score }}">{{ $state[$side][$score] }}</span></span> @endforeach
        </div>
    @endforeach
</div>
