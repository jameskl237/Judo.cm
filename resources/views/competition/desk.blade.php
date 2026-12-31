@php($links = 'plain shrink-0 rounded border border-hall/40 px-2.5 py-1 text-[max(12px,.62em)] font-semibold hover:bg-hall/15')
<div data-screen="desk" wire:poll.15s>
    @error('schedule') <p role="alert" class="fixed top-3 left-1/2 z-30 w-max max-w-[92vw] -translate-x-1/2 rounded-xl bg-rose px-4 py-3 font-semibold text-rose-ink shadow-lg">{{ $message }}</p> @enderror
    @if ($desk)
        <main wire:key="desk-{{ $contest->id }}" wire:ignore class="hall desk" x-data="desk(@js(['state' => $desk, 'channel' => "tatami.{$event->id}.{$tatami}", 'urls' => ['contest' => $contest->id, 'token' => csrf_token(), 'state' => route('desk.state', $contest), 'act' => route('desk.act', $contest), 'confirm' => route('desk.confirm', $contest), 'correct' => route('desk.correct', $contest), 'reopen' => route('desk.reopen', $contest)], 'texts' => ['offline' => __('Action non enregistrée : le serveur ne répond pas. Vérifiez le réseau, puis recommencez.'), 'expired' => __('Votre session a expiré : rechargez la page et reconnectez-vous. Le combat reprendra où il en est.'), 'refused' => __('Action refusée.')]]))"
            x-on:keydown.window="key($event)" x-on:keyup.window="$event.code === 'Space' && !$event.target.closest('input, select, textarea') && $event.preventDefault()">
            <header class="hall-head"><x-cm-flag style="width: 1.6em; height: 1.05em" /><a href="{{ route('events.contests', $event) }}" class="shrink-0" aria-label="{{ __('Judo.cm, retour aux combats') }}">Judo<span class="text-hall-gold">.cm</span></a>
                <h1 class="hall-chip bg-flag-yellow text-black">{{ __('Pupitre') }}</h1><span class="hall-chip bg-flag-red text-white">{{ __('Tatami :tatami', ['tatami' => $tatami]) }}</span>
                <small class="min-w-0 flex-1 truncate text-[max(12px,.72em)] text-hall/85" title="{{ $event->title }}{{ $contest->referees->isNotEmpty() ? ' '.__('· Arbitres : :join', ['join' => $contest->referees->pluck('user.full_name')->join(', ')]) : '' }}">{{ __('Combat :number · :weight_label · :stage · :value min', ['number' => $contest->number, 'weight_label' => $contest->draw->category->weightLabel(), 'stage' => $contest->stage(), 'value' => $desk['duration_ms'] / 60000]) }}</small>
                <span class="plain flex shrink-0 items-center gap-1.5 text-[max(12px,.62em)]"><i class="size-[.8em] rounded-full" x-bind:class="offline ? 'bg-flag-red' : 'bg-emerald-400'"></i><span x-text="offline ? @js(__('Connexion perdue')) : @js(__('Serveur connecté'))"></span></span>
                @if ($count > 1) @foreach (range(1, $count) as $number) @if ($number !== $tatami) <a href="{{ route('desk', [$event, $number]) }}" class="{{ $links }}">{{ __('Tatami :number', ['number' => $number]) }}</a> @endif @endforeach @endif
                <a href="{{ route('scoreboard', [$event, $tatami]) }}" target="_blank" class="{{ $links }}">{{ __('Tableau télé') }}</a><button type="button" data-sound x-on:click="$store.sound.toggle(); $el.blur()" class="{{ $links }}" x-bind:class="!$store.sound.live && 'text-hall-gold'" x-text="$store.sound.live ? @js(__('Couper le son')) : @js(__('Activer le son'))"></button><button type="button" x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); $el.blur()" class="{{ $links }} max-md:hidden">{{ __('Plein écran') }}</button><x-language-switcher dark wire:ignore class="text-base [:fullscreen_&]:hidden" /><x-theme-toggle hall class="[:fullscreen_&]:hidden" /></header>
            @foreach (['white' => [__('Blanc'), $contest->white, [1, 2, 3, 4, 5]], 'blue' => [__('Bleu'), $contest->blue, [6, 7, 8, 9, 0]]] as $side => [$color, $entry, $keys])
                <x-band :$entry :$side><div class="keys">
                    @foreach (['ippon' => __('Ippon'), 'waza_ari' => __('Waza-ari'), 'yuko' => __('Yuko'), 'shido' => __('Shido'), 'osaekomi' => __('Osaekomi :color', ['color' => $color])] as $type => $label)
                        <button type="button" class="{{ $type }}" x-on:click="act('{{ $type }}:{{ $side }}')" x-bind:disabled="!can('{{ $type }}:{{ $side }}')" aria-label="{{ $type === 'osaekomi' ? $label : "{$label} {$color}" }}">{{ $label }}<kbd aria-hidden="true">{{ $keys[$loop->index] }}</kbd></button>
                    @endforeach
                    @foreach (['hansoku_make' => __('Hansoku-make'), 'forfeit' => __('Forfait')] as $type => $label)
                        <button type="button" class="{{ $type }}" x-on:click="act('{{ $type }}:{{ $side }}', @js(__(':label contre :color, :person ?', ['label' => $label, 'color' => $color, 'person' => $entry->person_name])))" x-bind:disabled="!can('{{ $type }}:{{ $side }}')" aria-label="{{ $label }} {{ $color }}">{{ $label }}</button>
                    @endforeach
                </div></x-band>
            @endforeach
            <section class="time" aria-label="{{ __('Temps') }}">
                <div class="holdbox">
                    <p class="label" x-text="state.osaekomi ? (state.osaekomi.side === 'blue' ? @js(__('Osaekomi bleu')) : @js(__('Osaekomi blanc'))) : @js(__('Osaekomi'))"></p>
                    <template x-if="state.osaekomi"><div class="flex items-center justify-between gap-3"><b class="count" x-bind:class="state.osaekomi.side" x-text="hold"></b><button type="button" x-on:click="act('toketa')" class="rounded-md border-2 border-current px-[.6em] pt-[.45em] pb-[.3em] text-[calc(var(--u)*2.6)]">{{ __('Toketa') }}<kbd aria-hidden="true">T</kbd></button></div></template>
                    <template x-if="!state.osaekomi"><small>{{ __('Aucune immobilisation.') }}<br>{{ __('Yuko à :value s · waza-ari à :value_2 s · ippon à :value_3 s.', ['value' => $contest->rules['yuko_ms'] / 1000, 'value_2' => $contest->rules['waza_ari_ms'] / 1000, 'value_3' => $contest->rules['ippon_ms'] / 1000]) }}</small></template>
                </div>
                <div class="text-center"><p class="label" x-bind:class="state.golden && 'text-hall-gold!'" x-text="(state.golden ? @js(__('Golden score').' · ') : '') + (state.end ? (state.end.winner ? @js(__('Victoire :').' ') + @js(collect(App\Enums\WinReason::cases())->mapWithKeys(fn ($reason) => [$reason->value => $reason->label()]))[state.end.reason] : @js(__('Aucun vainqueur'))) : state.awaiting ? @js(__('Décision des arbitres')) : state.running ? @js(__('En cours')) : state.frozen ? @js(__('Sono-mama')) : @js(__('Arrêté')))"></p><x-hall-clock /></div>
                <div class="orders" x-show="state.awaiting">
                    @foreach (['white' => __('Blanc'), 'blue' => __('Bleu')] as $side => $color)
                        <button type="button" class="hantei {{ $side }}" x-on:click="act('decision:{{ $side }}')" x-bind:disabled="!can('decision:{{ $side }}')">{{ __('Hantei') }} {{ $color }}</button>
                    @endforeach
                </div>
                <div class="orders" x-show="!state.awaiting">
                    <button type="button" class="main" x-bind:class="state.running && 'stop'" x-on:click="act(main)" x-bind:disabled="!can(main)"><span x-text="@js(['hajime' => __('Hajime'), 'matte' => __('Matte'), 'yoshi' => __('Yoshi')])[main]"></span><kbd aria-hidden="true">{{ __('Espace') }}</kbd></button>
                    <button type="button" class="side" x-show="!state.frozen" x-on:click="act('sono_mama')" x-bind:disabled="!can('sono_mama')">{{ __('Sono-mama') }}<kbd aria-hidden="true">S</kbd></button>
                    <button type="button" class="side" x-show="state.frozen" x-on:click="act('matte')">{{ __('Matte') }}</button>
                </div>
            </section>
            <section class="foot" aria-label="{{ __('Résultat') }}">
                <p class="notice bg-rose text-rose-ink" x-show="error" x-text="error" role="alert"></p>
                <p class="notice bg-warm text-warm-ink" x-show="offline && !error" role="status">{{ __('Connexion perdue. Nouvel essai en cours…') }}</p>
                <div class="journal"><div class="flex items-center justify-between gap-3"><p class="label">{{ __('Dernières actions') }}</p>
                        <button type="button" class="fix" x-show="can('correct') || can('reopen')" x-on:click="openFix()" x-bind:disabled="pending > 0" x-text="can('reopen') ? @js(__('Rouvrir le résultat')) : @js(__('Corriger une décision'))"></button></div>
                    <p class="plain mt-1 text-[max(11px,calc(var(--u)*1.15))]" x-show="!state.actions.length">{{ __('Aucune action pour l’instant : appuyez sur Hajime.') }}</p>
                    <ol><template x-for="row in state.actions.slice(-6).reverse()" x-bind:key="row.sequence"><li x-bind:class="row.cancelled && 'line-through opacity-50'" x-text="row.time + ' · ' + row.label"></li></template></ol></div>
                <button type="button" class="undo" x-on:click="act('undo')" x-bind:disabled="!can('undo') || pending > 0">{{ __('Annuler la dernière action') }}<small x-show="state.last" x-text="state.last"></small></button>
                <button type="button" class="following" x-on:click="$wire.callNext($wire.nextId)" x-bind:disabled="state.state !== 'finished' || !$wire.nextId">{{ __('Nouveau combat') }}<span x-show="$wire.nextNumber" x-text="' ' + $wire.nextNumber"></span><small x-show="$wire.nextCategory" x-text="$wire.nextCategory"></small></button>
                <button type="button" class="validate" x-on:click="confirmResult()" x-bind:disabled="!state.end || state.state === 'finished' || pending > 0" x-text="state.state === 'finished' ? @js(__('Résultat validé')) : @js(__('Valider le résultat'))"></button>
            </section>
            <dialog x-ref="fix" class="fix-box" aria-labelledby="fix-title">
                <template x-if="can('reopen')"><form x-on:submit.prevent="reopen()">
                    <h2 id="fix-title">{{ __('Rouvrir le résultat') }}</h2>
                    <p>{{ __('Le combat redevient modifiable. Les combattants placés dans la suite du tirage en sortent, jusqu’à la nouvelle validation.') }}</p>
                    <label for="fix-reason">{{ __('Motif, gardé dans l’historique') }}</label>
                    <input id="fix-reason" x-model="reason" required minlength="3" maxlength="150" class="input">
                    <div class="choices"><button type="submit" class="strong" x-bind:disabled="reason.trim().length < 3">{{ __('Rouvrir le résultat') }}</button></div>
                </form></template>
                <template x-if="can('correct') && !fixing"><div>
                    <h2 id="fix-title">{{ __('Quelle décision corriger ?') }}</h2>
                    <div class="lines"><template x-for="row in correctable" x-bind:key="row.sequence"><button type="button" x-on:click="fixing = row" x-text="row.time + ' · ' + row.label"></button></template></div>
                </div></template>
                <template x-if="can('correct') && fixing"><div>
                    <h2 id="fix-title" x-text="fixing.time + ' · ' + fixing.label"></h2>
                    <p>{{ __('Remplacer par :') }}</p>
                    @foreach (['white' => __('Blanc'), 'blue' => __('Bleu')] as $side => $color)
                        <div class="choices {{ $side }}"><b>{{ $color }}</b><template x-for="choice in fixing.choices" x-bind:key="choice.value"><button type="button" x-on:click="correct(choice.value, '{{ $side }}')" x-bind:disabled="choice.value === fixing.decision && fixing.side === '{{ $side }}'" x-bind:aria-label="choice.label + ' ' + @js($color)" x-text="choice.label"></button></template></div>
                    @endforeach
                    <div class="choices"><button type="button" class="danger" x-on:click="correct()">{{ __('Retirer cette décision') }}</button><button type="button" x-on:click="fixing = null">{{ __('Choisir une autre décision') }}</button></div>
                </div></template>
                <p x-show="!can('correct') && !can('reopen')">{{ __('Le combat a changé : fermez cette fenêtre.') }}</p>
                <button type="button" class="close" x-on:click="$refs.fix.close()">{{ __('Fermer') }}</button>
            </dialog>
        </main>
    @else
        <main class="hall place-content-center justify-items-center gap-6 px-6 text-center">
            <p class="flex flex-wrap justify-center gap-3 text-2xl"><span class="hall-chip bg-flag-yellow text-black">{{ __('Pupitre') }}</span><span class="hall-chip bg-flag-red text-white">{{ __('Tatami :tatami', ['tatami' => $tatami]) }}</span></p>
            <h1 class="text-5xl sm:text-7xl">{{ $contest ? __('Combattants à connaître') : __('Aucun combat appelé') }}</h1>
            <p class="plain text-lg text-hall/80">{{ $next ? __('Prochain : combat :number · :category · :value – :value_2', ['number' => $next->number, 'category' => $next->draw->category->label, 'value' => $next->white?->person_name ?? App\Models\Contest::sourceLabel($next->white_from), 'value_2' => $next->blue?->person_name ?? App\Models\Contest::sourceLabel($next->blue_from)]) : __('Aucun autre combat à appeler.') }}</p>
            @if ($free && $next) <button type="button" wire:click="callNext('{{ $next->id }}')" wire:loading.attr="disabled" class="rounded-lg bg-flag-green text-white px-8 pt-5 pb-4 text-4xl hover:brightness-110">{{ __('Appeler le combat :number', ['number' => $next->number]) }}</button> @endif
            <p class="flex flex-wrap justify-center gap-2 text-xl">@if ($count > 1) @foreach (range(1, $count) as $number) @if ($number !== $tatami) <a href="{{ route('desk', [$event, $number]) }}" class="{{ $links }}">{{ __('Tatami :number', ['number' => $number]) }}</a> @endif @endforeach @endif<a href="{{ route('events.contests', $event) }}" class="{{ $links }}">{{ __('Combats') }}</a><a href="{{ route('scoreboard', [$event, $tatami]) }}" target="_blank" class="{{ $links }}">{{ __('Tableau télé') }}</a><x-theme-toggle hall /></p>
        </main>
    @endif
</div>
