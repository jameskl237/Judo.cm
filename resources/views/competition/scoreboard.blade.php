@php($who = fn ($entry, $from) => $entry?->person_name ?? App\Models\Contest::sourceLabel($from))
<div class="relative" wire:poll.5s>
    <button type="button" x-data x-on:click="document.documentElement.requestFullscreen()" class="absolute bottom-3 left-1/2 z-10 -translate-x-1/2 rounded-lg border border-white/40 bg-black/80 px-4 py-2 text-sm font-semibold text-white hover:bg-white/20 focus-visible:outline-3 focus-visible:outline-flag-yellow [:fullscreen_&]:hidden">Plein écran</button>
    @if ($board)
        <main wire:key="board-{{ $contest->id }}" wire:ignore class="hall board" x-data="scoreboard(@js(['state' => $board, 'contest' => $contest->id, 'channel' => "tatami.{$event->id}.{$tatami}", 'url' => route('scoreboard.state', $contest)]))">
            <header class="hall-head"><x-cm-flag style="width: 1.6em; height: 1.05em" /><span class="shrink-0">Judo<span class="text-flag-yellow">.cm</span></span><small class="min-w-0 flex-1 truncate text-[.7em] text-white/80">{{ $event->title }} · {{ $contest->draw->category->age_name }}</small>
                <span class="shrink-0 tracking-wide">{{ $contest->draw->category->weightLabel() }} · {{ $contest->stage() }}</span><span class="hall-chip bg-flag-red">Tatami {{ $tatami }}</span></header>
            <x-band :entry="$contest->white" :from="$contest->white_from" side="white" />
            <x-band :entry="$contest->blue" :from="$contest->blue_from" side="blue" />
            <footer>
                <div>
                    <template x-if="state.end"><div><p class="label" x-text="state.state === 'finished' ? 'Résultat validé' : 'Fin du combat'"></p><p class="big text-flag-yellow" x-text="state.end.winner ? state.end.label : 'Aucun vainqueur'"></p></div></template>
                    <template x-if="!state.end"><div><p class="label">Combat</p><p class="big">{{ $contest->number }}</p></div></template>
                </div>
                <div class="text-center"><p class="label" x-show="state.golden || state.frozen" x-text="state.golden ? 'Golden score' : 'Sono-mama'" x-bind:class="state.golden && 'text-flag-yellow!'"></p><x-hall-clock /></div>
                <div class="text-right" x-show="$wire.nextNumber && !state.osaekomi"><p class="label" x-text="'Suivant · ' + $wire.nextCategory"></p><p class="big text-flag-yellow" x-text="'Combat ' + $wire.nextNumber"></p></div>
                <template x-if="state.osaekomi"><div class="flex items-center justify-end gap-[2vw]"><p class="label">Osaekomi</p><b class="count" x-bind:class="state.osaekomi.side" x-text="hold"></b></div></template>
            </footer>
        </main>
    @else
        <main class="hall place-content-center justify-items-center gap-[3vh] px-[5vw] text-center">
            <h1 class="text-[min(16vw,28vh)] text-flag-yellow">Tatami {{ $tatami }}</h1><p class="text-[min(4vw,7vh)]">{{ $event->title }}</p>
            <p class="plain text-[min(2.2vw,4vh)] text-white/75">{{ $next ? 'Premier combat : '.$who($next->white, $next->white_from).' – '.$who($next->blue, $next->blue_from) : 'Le premier combat s’affichera ici.' }}</p>
        </main>
    @endif
</div>
