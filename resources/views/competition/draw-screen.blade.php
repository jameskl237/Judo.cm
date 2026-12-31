@php
    $people = fn (int $count): string => $count.' '.($count > 1 ? __('athlètes') : __('athlète'));
@endphp
<div wire:poll.15s>
    @if ($draw)
        @php
            $boxes = collect($reveal['boxes']);
            $halves = $reveal['tree'] ? $boxes->split(2) : collect([$boxes]);
            $rows = $reveal['tree'] ? $halves->max->count() : (int) ceil($boxes->count() / 2);
        @endphp
        <main wire:key="reveal-{{ $draw->id }}" wire:ignore data-screen="draw" @class(['reveal', 'reveal-tree' => $reveal['tree']]) style="--rows: {{ max(2, $rows) }}"
            x-data="drawShow(@js(['order' => $reveal['order'], 'chain' => $chain]))" x-on:keydown.window="key($event)" x-on:mousemove="stir()" x-on:touchstart.passive="stir()">
            <x-flag />
            <header class="reveal-head">
                <div class="min-w-0"><h1>{{ $draw->category->label }}</h1><p>{{ $event->title }} · {{ $draw->format->label() }}</p></div>
                <p class="reveal-count" aria-hidden="true"><b x-text="Object.keys(placed).length">0</b> / {{ count($reveal['order']) }}</p>
            </header>
            <div class="reveal-stage">
                @foreach ($halves as $index => $half)
                    <section @class(['reveal-half', 'is-right' => $index === 1])>
                        <ol class="reveal-boxes">@foreach ($half as $box) <x-reveal-box :$box /> @endforeach</ol>
                        @if ($reveal['tree'])
                            @for ($count = intdiv($half->count(), 2); $count >= 1; $count = intdiv($count, 2)) <div class="reveal-links" aria-hidden="true">@for ($i = 0; $i < $count; $i++) <i></i> @endfor</div> @endfor
                        @endif
                    </section>
                @endforeach
                <section class="reveal-drum" x-bind:class="{ 'is-spinning': stage === 'drawing' && ! landed && ! paused, 'is-landed': stage === 'drawing' && landed }">
                    <div x-show="stage === 'ready'"><p class="reveal-label">{{ __('Tirage au sort') }}</p><p class="reveal-name">{{ $people(count($reveal['order'])) }}</p></div>
                    <div x-cloak x-show="stage === 'drawing'">
                        <p class="reveal-label" x-text="current.seed ? @js(__('Tête de série')) + ' ' + current.seed : @js(__('Athlète tiré au sort'))"></p>
                        <p class="reveal-name" x-text="name" aria-hidden="true"></p>
                        <p class="reveal-club" x-text="landed ? current.club : ' '"></p>
                        <p class="reveal-place" x-bind:class="! landed && 'invisible'" x-text="current.place"></p>
                    </div>
                    <div x-cloak x-show="stage === 'done'"><p class="reveal-label">{{ __('Tirage terminé') }}</p><p class="reveal-name">{{ __('Bonne chance à tous !') }}</p></div>
                    <p class="sr-only" aria-live="polite" x-text="landed ? current.name + ', ' + current.place : ''"></p>
                </section>
            </div>
            <nav class="reveal-tools" x-bind:class="quiet && 'is-quiet'" aria-label="{{ __('Commandes du tirage') }}">
                <button type="button" x-show="stage === 'ready'" x-on:click="start(); $el.blur()" class="is-main">{{ __('Lancer le tirage') }}</button>
                <button type="button" x-cloak x-show="stage === 'drawing'" x-on:click="toggle(); $el.blur()" class="is-main" x-text="paused ? @js(__('Reprendre')) : @js(__('Pause'))"></button>
                <button type="button" x-cloak x-show="stage === 'drawing'" x-on:click="skip(); $el.blur()">{{ __('Placer tout de suite') }}</button>
                <button type="button" x-show="stage !== 'done'" x-on:click="finish()">{{ __('Tout afficher') }}</button>
                @if ($published->last()->id !== $draw->id) <button type="button" x-cloak x-show="stage === 'done'" x-on:click="$wire.next()" class="is-main">{{ __('Catégorie suivante') }}</button> @endif
                <button type="button" x-on:click="$wire.open('')">{{ __('Catégories') }}</button>
                <button type="button" x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); $el.blur()">{{ __('Plein écran') }}</button>
            </nav>
        </main>
    @else
        <main class="flex min-h-screen flex-col">
            <x-flag />
            <header class="flex flex-wrap items-center justify-between gap-4 px-6 py-5"><div><h1 class="text-2xl font-extrabold sm:text-4xl">{{ __('Tirage animé') }}</h1><p class="mt-1 text-hall/75">{{ $event->title }} · {{ $event->dates }}</p></div>
                <div class="flex items-center gap-3" wire:ignore><x-language-switcher dark /><x-theme-toggle hall /></div></header>
            @if ($published->isEmpty())
                <p class="grid flex-1 place-items-center px-8 text-center text-2xl font-semibold text-hall/75">{{ $category !== '' ? __('Le tirage de cette catégorie n’est pas publié, ou il a été retiré.') : __('Aucun tirage publié pour le moment.') }}</p>
            @else
                <section class="px-6 pb-10">
                    <p class="mb-5 max-w-3xl text-hall/75">{{ __('Choisissez une catégorie. Le tirage publié se rejoue nom par nom. Espace : lancer ou mettre en pause ; flèche droite : placer tout de suite.') }}</p>
                    @if ($published->count() > 1) <button type="button" wire:click="open('{{ $published->first()->event_category_id }}', true)" class="btn btn-primary mb-6">{{ __('Enchaîner toutes les catégories') }}</button> @endif
                    <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($published as $row)
                            <li wire:key="{{ $row->id }}"><button type="button" wire:click="open('{{ $row->event_category_id }}')" class="w-full rounded-2xl bg-hall/8 p-5 text-left hover:bg-hall/15 focus-visible:outline-3 focus-visible:outline-hall-gold">
                                <span class="block text-xl font-extrabold">{{ $row->category->label }}</span><span class="mt-1 block text-hall/75">{{ $people(count($row->entrants)) }} · {{ $row->format->label() }}</span></button></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </main>
    @endif
</div>
