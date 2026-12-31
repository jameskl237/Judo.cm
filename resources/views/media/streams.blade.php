<div class="max-w-4xl space-y-6" wire:poll.10s>
    <x-page-header :title="__('Direct vidéo')" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ route('events.contests', $event) }}" class="btn btn-light">{{ __('Combats') }}</a>
        <a href="{{ route('calendar.live', $event) }}" target="_blank" class="btn btn-light">{{ __('Page du public') }}</a>
    </x-page-header>
    <x-status />
    <x-form-errors name="stream" />
    <x-form-errors name="delay" />
    @if (! $editable) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('L’événement est annulé ou terminé : le public ne voit plus de direct.') }}</p> @endif
    @unless ($reachable) <p role="alert" class="rounded-xl bg-rose px-4 py-3 text-sm text-rose-ink">{{ __('Le serveur vidéo ne répond pas : aucune caméra ne peut diffuser pour le moment.') }}</p> @endunless
    <p class="text-muted">{{ __('Filmez avec ce téléphone ou cet ordinateur, ou branchez une caméra ou un encodeur (RTMP ou SRT) avec l’adresse et la clé du tatami.') }}</p>
    <ul class="grid gap-4">
        @foreach ($tatamis as $tatami)
            @php($stream = $streams->get($tatami))
            <li wire:key="tatami-{{ $tatami }}" class="card">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="mr-auto text-lg font-extrabold">{{ __('Tatami :tatami', ['tatami' => $tatami]) }}</h2>
                    <x-badge :tone="$stream?->live_since ? 'red' : ($stream ? 'yellow' : 'gray')">{{ $stream?->live_since ? __('En direct depuis :time', ['time' => $stream->live_since->timezone('Africa/Douala')->format('H:i')]) : ($stream ? __('En attente de la caméra') : __('Pas de direct')) }}</x-badge>
                </div>
                @if ($stream)
                    @if ($showing === $stream->id)
                        <x-details class="mt-4" :rows="[__('Adresse RTMP') => $stream->address('rtmp_url'), __('Clé') => $stream->stream_key, ...($stream->srt_url ? [__('Adresse SRT') => $stream->address('srt_url')] : [])]" />
                        <p class="mt-3 text-sm text-muted">{{ __('Gardez la clé secrète : elle permet de diffuser à la place de la caméra. Si elle a circulé, arrêtez le direct puis préparez-le de nouveau.') }}</p>
                    @endif
                    <div class="mt-4 flex flex-wrap gap-3">
                        <button type="button" wire:click="show('{{ $stream->id }}')" aria-expanded="{{ $showing === $stream->id ? 'true' : 'false' }}" class="btn btn-light">{{ $showing === $stream->id ? __('Masquer la clé') : __('Afficher l’adresse et la clé') }}</button>
                        @if ($editable && ! $stream->live_since) <a href="{{ route('events.camera', [$event, $tatami]) }}" class="btn btn-primary"><x-icon name="video" />{{ __('Filmer avec cet appareil') }}</a> @endif
                        <button type="button" wire:click="close('{{ $stream->id }}')" wire:confirm="{{ __('Arrêter le direct du tatami :tatami ? La clé de la caméra ne marchera plus.', ['tatami' => $tatami]) }}" class="btn btn-danger">{{ __('Arrêter le direct') }}</button>
                    </div>
                    <form wire:key="delay-{{ $stream->id }}-{{ $stream->delay_seconds }}" x-data="{ seconds: '{{ $stream->delay_seconds }}' }" x-on:submit.prevent="$wire.setDelay('{{ $stream->id }}', String(seconds))" class="mt-5 border-t border-line pt-4">
                        <label for="delay-{{ $tatami }}" class="mb-1.5 block text-sm font-semibold">{{ __('Retard de l’image, en secondes') }}</label>
                        <div class="flex gap-3"><input id="delay-{{ $tatami }}" x-model="seconds" inputmode="numeric" maxlength="2" class="input w-20! text-center"><button class="btn btn-light">{{ __('Enregistrer') }}</button></div>
                        <p class="mt-1.5 text-sm text-muted">{{ __('Ouvrez la page du public à côté du tatami et comptez les secondes entre un geste et son arrivée à l’écran. Le score posé sur l’image attend autant.') }}</p>
                    </form>
                @elseif ($editable)
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('events.camera', [$event, $tatami]) }}" class="btn btn-primary"><x-icon name="video" />{{ __('Filmer avec cet appareil') }}</a>
                        <button type="button" wire:click="open({{ $tatami }})" wire:loading.attr="disabled" class="btn btn-light">{{ __('Brancher une caméra') }}</button>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
    <section class="card" aria-labelledby="videos-title">
        <h2 id="videos-title" class="text-lg font-extrabold">{{ __('Vidéos des combats') }}</h2>
        <p class="mt-1 text-muted">{{ __('Chaque combat filmé est découpé tout seul, de hajime à la fin, dans les minutes qui suivent son résultat.') }}</p>
        <x-details class="mt-4" :rows="[__('Prêtes') => $videos['ready'], __('À découper') => $videos['waiting']]" />
        <div class="mt-4 flex flex-wrap gap-3">
            @if ($videos['waiting']) <button type="button" wire:click="cut" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Découper maintenant') }}</button> @endif
            <a href="{{ route('events.videos.add', $event) }}" class="btn btn-light"><x-icon name="plus" />{{ __('Ajouter une vidéo') }}</a>
            @if ($videos['ready']) <a href="{{ route('videos', ['competition' => $event->id]) }}" target="_blank" class="btn btn-light">{{ __('Voir les vidéos') }}</a> @endif
        </div>
    </section>
</div>
