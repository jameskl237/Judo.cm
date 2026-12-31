@php
    $hour = fn ($date) => $date->timezone('Africa/Douala')->format('H:i');
    $columns = count($tatamis) <= 4 ? max(1, count($tatamis)) : (int) ceil(count($tatamis) / 2);
@endphp
<div wire:poll.5s class="flex min-h-screen flex-col">
    <x-flag />
    <header class="flex flex-wrap items-center justify-between gap-x-8 gap-y-2 px-[1.5vw] py-[1.2vh]">
        <div><h1 class="text-[clamp(1.25rem,1.9vw,2.6rem)] leading-tight font-extrabold">{{ $event->title }}</h1><p class="text-[clamp(.9rem,1vw,1.4rem)] text-hall/70">{{ __('Appel des combats:choice', ['choice' => $day && count($days) > 1 ? ' · '.Carbon\CarbonImmutable::parse($day)->isoFormat(__('dddd D MMMM')) : '']) }}</p></div>
        <div class="flex items-center gap-5"><x-language-switcher dark wire:ignore class="[:fullscreen_&]:hidden" /><x-theme-toggle hall class="[:fullscreen_&]:hidden" /><button type="button" x-data x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()" class="rounded-xl border border-hall/30 px-4 py-2 text-sm font-semibold hover:bg-hall/10 focus-visible:outline-2 focus-visible:outline-hall [:fullscreen_&]:hidden">{{ __('Plein écran') }}</button>
            <p class="text-[clamp(1.5rem,2.6vw,3.6rem)] leading-none font-extrabold tabular-nums">{{ $hour(now()) }}</p></div>
    </header>
    @if ($tatamis === [])
        <p class="grid flex-1 place-items-center px-8 text-center text-3xl font-semibold text-hall/70">{{ __('L’ordre de passage n’est pas encore prêt.') }}</p>
    @else
        <main class="grid flex-1 gap-[1vw] px-[1.5vw] pb-[1.5vw] text-[clamp(.95rem,1.15vw,1.7rem)] max-md:grid-cols-1!" style="grid-template-columns: repeat({{ $columns }}, minmax(0, 1fr))">
            @foreach ($tatamis as $number => ['current' => $current, 'next' => $next])
                <section wire:key="tatami-{{ $number }}" class="flex min-w-0 flex-col rounded-2xl bg-hall/8 p-[1em]">
                    <h2 class="mb-[.5em] text-[1.7em] leading-none font-extrabold text-hall-gold">{{ __('Tatami :number', ['number' => $number]) }}</h2>
                    <div wire:key="now-{{ $current?->id }}">
                        <p class="mb-[.35em] flex flex-wrap items-baseline justify-between gap-x-3 font-bold"><span>{{ __('En cours') }}</span>@if ($current) <span class="text-[.85em] font-medium text-hall/75">{{ __(':category · combat :number', ['category' => $current->draw->category->label, 'number' => $current->number]) }}</span> @endif</p>
                        @if ($current)
                            <div class="overflow-hidden rounded-xl"><x-call-side :entry="$current->white" :from="$current->white_from" large /><x-call-side :entry="$current->blue" :from="$current->blue_from" large blue /></div>
                        @else
                            <p class="rounded-xl border border-dashed border-hall/30 px-[1em] py-[1.4em] text-center text-hall/70">{{ __('Pas encore commencé') }}</p>
                        @endif
                    </div>
                    @if ($ready = $next->first())
                        <div wire:key="ready-{{ $ready->id }}" class="mt-[1em]">
                            <p class="mb-[.35em] flex flex-wrap items-baseline justify-between gap-x-3 font-bold text-hall-gold"><span>{{ __('Préparez-vous') }}</span><span class="text-[.85em] font-medium text-hall/75">{{ __(':category · combat :number', ['category' => $ready->draw->category->label, 'number' => $ready->number]) }}</span></p>
                            <div class="overflow-hidden rounded-xl"><x-call-side :entry="$ready->white" :from="$ready->white_from" /><x-call-side :entry="$ready->blue" :from="$ready->blue_from" blue /></div>
                        </div>
                    @elseif ($current)
                        <p class="mt-[1em] text-hall/70">{{ __('Dernier combat de la journée sur ce tatami.') }}</p>
                    @endif
                    @if ($next->count() > 1)
                        <ol class="mt-[1em] divide-y divide-hall/15 text-[.9em]">
                            @foreach ($next->slice(1, $columns < count($tatamis) ? 2 : 4) as $contest)
                                <li wire:key="{{ $contest->id }}" class="flex gap-[.9em] py-[.5em]"><span class="shrink-0 font-bold tabular-nums">{{ $hour($expected[$contest->id]) }}</span>
                                    <span class="min-w-0"><span class="block font-semibold">{{ $contest->white?->person_name ?? App\Models\Contest::sourceLabel($contest->white_from) }} – {{ $contest->blue?->person_name ?? App\Models\Contest::sourceLabel($contest->blue_from) }}</span><span class="text-[.9em] text-hall/70">{{ $contest->draw->category->label }}</span></span></li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            @endforeach
        </main>
    @endif
</div>
