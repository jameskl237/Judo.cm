@php($who = fn ($entry, $from) => $entry?->person_name ?? App\Models\Contest::sourceLabel($from))
<div class="relative" data-screen="board" wire:poll.5s>
    <div wire:ignore class="absolute bottom-3 left-1/2 z-10 flex -translate-x-1/2 items-center gap-2 [:fullscreen_&]:hidden">
    <x-language-switcher dark class="[&>form]:bottom-full [&>form]:mb-2" /><x-theme-toggle hall />
    <button type="button" x-data x-on:click="document.documentElement.requestFullscreen()" class="rounded-lg border border-hall/40 bg-stage/80 px-4 py-2 text-sm font-semibold text-hall hover:bg-hall/20 focus-visible:outline-3 focus-visible:outline-hall-gold ">{{ __('Plein écran') }}</button>
    <button type="button" data-sound x-data x-on:click="$store.sound.toggle(); $el.blur()" class="rounded-lg border border-hall/40 bg-stage/80 px-4 py-2 text-sm font-semibold text-hall hover:bg-hall/20 focus-visible:outline-3 focus-visible:outline-hall-gold" x-text="$store.sound.live ? @js(__('Couper le son')) : @js(__('Activer le son'))"></button>
    </div>
    @if ($board)
        <main wire:key="board-{{ $contest->id }}" wire:ignore class="hall board" x-data="scoreboard(@js(['state' => $board, 'contest' => $contest->id, 'channel' => "tatami.{$event->id}.{$tatami}", 'url' => route('scoreboard.state', $contest)]))">
            <header class="hall-head"><x-cm-flag style="width: 1.6em; height: 1.05em" /><span class="shrink-0">Judo<span class="text-hall-gold">.cm</span></span><small class="min-w-0 flex-1 truncate text-[.7em] text-hall/80">{{ $event->title }} · {{ __($contest->draw->category->age_name) }}</small>
                <span class="shrink-0 tracking-wide">{{ $contest->draw->category->weightLabel() }} · {{ $contest->stage() }}</span><span class="hall-chip bg-flag-red text-white">{{ __('Tatami :tatami', ['tatami' => $tatami]) }}</span></header>
            <x-band :entry="$contest->white" :from="$contest->white_from" side="white" />
            <x-band :entry="$contest->blue" :from="$contest->blue_from" side="blue" />
            <footer>
                <div>
                    <template x-if="state.end"><div><p class="label" x-text="state.state === 'finished' ? @js(__('Résultat validé')) : @js(__('Fin du combat'))"></p><p class="big text-hall-gold" x-text="state.end.winner ? @js(collect(App\Enums\WinReason::cases())->mapWithKeys(fn ($reason) => [$reason->value => $reason->label()]))[state.end.reason] : @js(__('Aucun vainqueur'))"></p></div></template>
                    <template x-if="!state.end"><div><p class="label">{{ __('Combat') }}</p><p class="big">{{ $contest->number }}</p></div></template>
                </div>
                <div class="text-center"><p class="label" x-show="state.golden || state.frozen || state.awaiting" x-text="state.awaiting ? @js(__('Hantei')) : state.golden ? @js(__('Golden score')) : @js(__('Sono-mama'))" x-bind:class="(state.golden || state.awaiting) && 'text-hall-gold!'"></p><x-hall-clock /></div>
                <div class="text-right" x-show="$wire.nextNumber && !state.osaekomi"><p class="label" x-text="@js(__('Suivant').' · ') + $wire.nextCategory"></p><p class="big text-hall-gold" x-text="@js(__('Combat').' ') + $wire.nextNumber"></p></div>
                <template x-if="state.osaekomi"><div class="flex items-center justify-end gap-[2vw]"><p class="label">{{ __('Osaekomi') }}</p><b class="count" x-bind:class="state.osaekomi.side" x-text="hold"></b></div></template>
            </footer>
        </main>
    @else
        <main class="hall place-content-center justify-items-center gap-[3vh] px-[5vw] text-center">
            <h1 class="text-[min(16vw,28vh)] text-hall-gold">{{ __('Tatami :tatami', ['tatami' => $tatami]) }}</h1><p class="text-[min(4vw,7vh)]">{{ $event->title }}</p>
            <p class="plain text-[min(2.2vw,4vh)] text-hall/75">{{ $next ? __('Premier combat : :who – :who_2', ['who' => $who($next->white, $next->white_from), 'who_2' => $who($next->blue, $next->blue_from)]) : __('Le premier combat s’affichera ici.') }}</p>
        </main>
    @endif
</div>
