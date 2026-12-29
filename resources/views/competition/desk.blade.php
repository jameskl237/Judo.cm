@php($links = 'plain shrink-0 rounded border border-white/40 px-2.5 py-1 text-[max(12px,.62em)] font-semibold hover:bg-white/15')
<div wire:poll.15s>
    @error('schedule') <p role="alert" class="fixed top-3 left-1/2 z-30 w-max max-w-[92vw] -translate-x-1/2 rounded-xl bg-rose px-4 py-3 font-semibold text-rose-ink shadow-lg">{{ $message }}</p> @enderror
    @if ($desk)
        <main wire:key="desk-{{ $contest->id }}" wire:ignore class="hall desk" x-data="desk(@js(['state' => $desk, 'channel' => "tatami.{$event->id}.{$tatami}", 'urls' => ['contest' => $contest->id, 'token' => csrf_token(), 'state' => route('desk.state', $contest), 'act' => route('desk.act', $contest), 'confirm' => route('desk.confirm', $contest)]]))"
            x-on:keydown.window="key($event)" x-on:keyup.window="$event.code === 'Space' && !$event.target.closest('input, select, textarea') && $event.preventDefault()">
            <header class="hall-head"><x-cm-flag style="width: 1.6em; height: 1.05em" /><a href="{{ route('events.contests', $event) }}" class="shrink-0" aria-label="Judo.cm, retour aux combats">Judo<span class="text-flag-yellow">.cm</span></a>
                <h1 class="hall-chip bg-flag-yellow text-black">Pupitre</h1><span class="hall-chip bg-flag-red">Tatami {{ $tatami }}</span>
                <small class="min-w-0 flex-1 truncate text-[max(12px,.72em)] text-white/85" title="{{ $event->title }}{{ $contest->referees->isNotEmpty() ? ' · Arbitres : '.$contest->referees->pluck('user.full_name')->join(', ') : '' }}">Combat {{ $contest->number }} · {{ $contest->draw->category->weightLabel() }} · {{ $contest->stage() }} · {{ $desk['duration_ms'] / 60000 }} min</small>
                <span class="plain flex shrink-0 items-center gap-1.5 text-[max(12px,.62em)]"><i class="size-[.8em] rounded-full" x-bind:class="offline ? 'bg-flag-red' : 'bg-emerald-400'"></i><span x-text="offline ? 'Connexion perdue' : 'Serveur connecté'"></span></span>
                @if ($count > 1) @foreach (range(1, $count) as $number) @if ($number !== $tatami) <a href="{{ route('desk', [$event, $number]) }}" class="{{ $links }}">Tatami {{ $number }}</a> @endif @endforeach @endif
                <a href="{{ route('scoreboard', [$event, $tatami]) }}" target="_blank" class="{{ $links }}">Tableau télé</a><button type="button" x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); $el.blur()" class="{{ $links }} max-md:hidden">Plein écran</button></header>
            @foreach (['white' => ['Blanc', $contest->white, [1, 2, 3, 4, 5]], 'blue' => ['Bleu', $contest->blue, [6, 7, 8, 9, 0]]] as $side => [$color, $entry, $keys])
                <x-band :$entry :$side><div class="keys">
                    @foreach (['ippon' => 'Ippon', 'waza_ari' => 'Waza-ari', 'yuko' => 'Yuko', 'shido' => 'Shido', 'osaekomi' => "Osaekomi {$color}"] as $type => $label)
                        <button type="button" class="{{ $type }}" x-on:click="act('{{ $type }}:{{ $side }}')" x-bind:disabled="!can('{{ $type }}:{{ $side }}')" aria-label="{{ $type === 'osaekomi' ? $label : "{$label} {$color}" }}">{{ $label }}<kbd aria-hidden="true">{{ $keys[$loop->index] }}</kbd></button>
                    @endforeach
                    @foreach (['hansoku_make' => 'Hansoku-make', 'forfeit' => 'Forfait'] as $type => $label)
                        <button type="button" class="{{ $type }}" x-on:click="act('{{ $type }}:{{ $side }}', @js("{$label} contre {$color}, {$entry->person_name} ?"))" x-bind:disabled="!can('{{ $type }}:{{ $side }}')" aria-label="{{ $label }} {{ $color }}">{{ $label }}</button>
                    @endforeach
                </div></x-band>
            @endforeach
            <section class="time" aria-label="Temps">
                <div class="holdbox">
                    <p class="label" x-text="state.osaekomi ? 'Osaekomi ' + (state.osaekomi.side === 'blue' ? 'bleu' : 'blanc') : 'Osaekomi'"></p>
                    <template x-if="state.osaekomi"><div class="flex items-center justify-between gap-3"><b class="count" x-bind:class="state.osaekomi.side" x-text="hold"></b><button type="button" x-on:click="act('toketa')" class="rounded-md border-2 border-current px-[.6em] pt-[.45em] pb-[.3em] text-[calc(var(--u)*2.6)]">Toketa<kbd aria-hidden="true">T</kbd></button></div></template>
                    <template x-if="!state.osaekomi"><small>Aucune immobilisation.<br>Yuko à {{ $contest->rules['yuko_ms'] / 1000 }} s · waza-ari à {{ $contest->rules['waza_ari_ms'] / 1000 }} s · ippon à {{ $contest->rules['ippon_ms'] / 1000 }} s.</small></template>
                </div>
                <div class="text-center"><p class="label" x-bind:class="state.golden && 'text-flag-yellow!'" x-text="(state.golden ? 'Golden score · ' : '') + (state.end ? (state.end.winner ? 'Victoire : ' + state.end.label : 'Aucun vainqueur') : state.running ? 'En cours' : state.frozen ? 'Sono-mama' : 'Arrêté')"></p><x-hall-clock /></div>
                <div class="orders">
                    <button type="button" class="main" x-bind:class="state.running && 'stop'" x-on:click="act(main)" x-bind:disabled="!can(main)"><span x-text="{ hajime: 'Hajime', matte: 'Matte', yoshi: 'Yoshi' }[main]"></span><kbd aria-hidden="true">Espace</kbd></button>
                    <button type="button" class="side" x-show="!state.frozen" x-on:click="act('sono_mama')" x-bind:disabled="!can('sono_mama')">Sono-mama<kbd aria-hidden="true">S</kbd></button>
                    <button type="button" class="side" x-show="state.frozen" x-on:click="act('matte')">Matte</button>
                </div>
            </section>
            <section class="foot" aria-label="Résultat">
                <p class="notice bg-rose text-rose-ink" x-show="error" x-text="error" role="alert"></p>
                <p class="notice bg-warm text-warm-ink" x-show="offline && !error" role="status">Connexion perdue. Nouvel essai en cours…</p>
                <div class="journal"><p class="label">Dernières actions</p>
                    <p class="plain mt-1 text-[max(11px,calc(var(--u)*1.15))]" x-show="!state.actions.length">Aucune action pour l’instant : appuyez sur Hajime.</p>
                    <ol><template x-for="row in state.actions.slice(-6).reverse()" x-bind:key="row.sequence"><li x-bind:class="row.cancelled && 'line-through opacity-50'" x-text="row.time + ' · ' + row.label"></li></template></ol></div>
                <button type="button" class="undo" x-on:click="act('undo')" x-bind:disabled="!can('undo') || pending > 0">Annuler la dernière action<small x-show="state.last" x-text="state.last"></small></button>
                <button type="button" class="following" x-on:click="$wire.callNext($wire.nextId)" x-bind:disabled="state.state !== 'finished' || !$wire.nextId">Nouveau combat<span x-show="$wire.nextNumber" x-text="' ' + $wire.nextNumber"></span><small x-show="$wire.nextCategory" x-text="$wire.nextCategory"></small></button>
                <button type="button" class="validate" x-on:click="confirmResult()" x-bind:disabled="!state.end || state.state === 'finished' || pending > 0" x-text="state.state === 'finished' ? 'Résultat validé' : 'Valider le résultat'"></button>
            </section>
        </main>
    @else
        <main class="hall place-content-center justify-items-center gap-6 px-6 text-center">
            <p class="flex flex-wrap justify-center gap-3 text-2xl"><span class="hall-chip bg-flag-yellow text-black">Pupitre</span><span class="hall-chip bg-flag-red">Tatami {{ $tatami }}</span></p>
            <h1 class="text-5xl sm:text-7xl">{{ $contest ? 'Combattants à connaître' : 'Aucun combat appelé' }}</h1>
            <p class="plain text-lg text-white/80">{{ $next ? "Prochain : combat {$next->number} · {$next->draw->category->label} · ".($next->white?->person_name ?? App\Models\Contest::sourceLabel($next->white_from)).' – '.($next->blue?->person_name ?? App\Models\Contest::sourceLabel($next->blue_from)) : 'Aucun autre combat à appeler.' }}</p>
            @if ($free && $next) <button type="button" wire:click="callNext('{{ $next->id }}')" wire:loading.attr="disabled" class="rounded-lg bg-flag-green px-8 pt-5 pb-4 text-4xl hover:brightness-110">Appeler le combat {{ $next->number }}</button> @endif
            <p class="flex flex-wrap justify-center gap-2 text-xl">@if ($count > 1) @foreach (range(1, $count) as $number) @if ($number !== $tatami) <a href="{{ route('desk', [$event, $number]) }}" class="{{ $links }}">Tatami {{ $number }}</a> @endif @endforeach @endif<a href="{{ route('events.contests', $event) }}" class="{{ $links }}">Combats</a><a href="{{ route('scoreboard', [$event, $tatami]) }}" target="_blank" class="{{ $links }}">Tableau télé</a></p>
        </main>
    @endif
</div>
